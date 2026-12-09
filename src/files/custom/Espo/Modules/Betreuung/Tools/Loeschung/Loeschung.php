<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Loeschung;

use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Core\FileStorage\Manager as FileStorage;
use Espo\Entities\Attachment;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Fristen\Betreuungsende;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Akte endgültig löschen (Plan 14b, ADR 0018) – nur Admins, nur nach Ablauf von „Aufbewahrung bis“. Weg sind danach
 * (aus der Datenbank, nicht nur als gelöscht markiert): die Person mit allem, was an ihr hängt, Vorgänge mit Aufgaben,
 * Terminen, Telefonaten und E-Mails, Verlauf, Vergütungsabrechnungen, Dokumente nur dieser Person samt Dateien,
 * Kontaktpersonen ohne Rolle in einer anderen Akte und ohne Institution, nicht mehr benutzte E-Mail-Adressen und
 * Telefonnummern; in paperless die Dokumente nur mit ihrem Tag (samt Papierkorb) und der Tag selbst. Dokumente und
 * paperless-Dokumente anderer Personen verlieren nur die Verknüpfung bzw. den Tag; Institutionen bleiben.
 * Übrig bleibt ein Löschprotokoll ohne Namen (Art. 5 Abs. 2 DSGVO).
 */
class Loeschung
{
    /** Bezeichnungen im Umfang und im Protokoll, zugleich die Löschreihenfolge */
    private const ARTEN = ['BetreuungMerkmal' => 'Stammblatt-Zeilen', 'BetreuungAngabe' => 'Angaben', 'BetreuungZiel' => 'Ziele',
        'BetreuungZahlung' => 'Zahlungen', 'BetreuungBuchung' => 'Kontobewegungen', 'BetreuungVermoegensstand' => 'Vermögensstände',
        'BetreuungVermoegen' => 'Vermögensposten', 'BetreuungGenehmigung' => 'Genehmigungen', 'BetreuungAbrechnung' => 'Vergütungsabrechnungen',
        'Task' => 'Aufgaben', 'Meeting' => 'Termine', 'Call' => 'Telefonate', 'Email' => 'E-Mails', 'Case' => 'Vorgänge',
        'Document' => 'Dokumente', 'Contact' => 'Kontaktpersonen', 'Note' => 'Verlaufseinträge', 'Attachment' => 'Dateien',
        'Betreuter' => 'Akte'];
    private const AN_DER_PERSON = ['BetreuungMerkmal', 'BetreuungAngabe', 'BetreuungZiel', 'BetreuungZahlung', 'BetreuungVermoegen',
        'BetreuungVermoegensstand', 'BetreuungBuchung', 'BetreuungGenehmigung', 'BetreuungAbrechnung', 'Case', 'Task'];

    public function __construct(
        private EntityManager $entityManager,
        private User $user,
        private Client $paperless,
        private FileStorage $fileStorage,
    ) {}

    /**
     * Was beim Löschen wegfällt – für die Freigabe.
     *
     * @return array{person: array<string, mixed>, anzahl: array<string, int>, kontakte: list<array{id: string, name: string}>,
     *     dokumenteBleiben: int, paperless: array{aktiv: bool, loeschen: int, tagEntfernen: int, fehler: ?string}}
     */
    public function umfang(string $personId): array
    {
        $p = $this->person($personId);
        $s = $this->sammeln($p);
        $paperless = ['aktiv' => false, 'loeschen' => 0, 'tagEntfernen' => 0, 'fehler' => null];

        if ($p->get('paperlessTagId') && $this->paperless->isEnabled()) {
            try {
                $plan = $this->paperlessPlanFuer($p);
                $paperless = ['aktiv' => true, 'loeschen' => count($plan['loeschen']), 'tagEntfernen' => count($plan['tagEntfernen']), 'fehler' => null];
            } catch (Error $e) {
                $paperless['fehler'] = $e->getMessage();
            }
        }

        return [
            'person' => ['name' => (string) $p->get('name'), 'aktennummer' => $p->get('aktennummer'), 'status' => $p->get('status'),
                'aufbewahrungBis' => $p->get('aufbewahrungBis'), 'faellig' => $this->faellig($p)],
            'anzahl' => array_map('count', $s['ids']),
            'kontakte' => array_values(array_map(fn ($c) => ['id' => $c->getId(), 'name' => (string) $c->get('name')], $s['kontakte'])),
            'dokumenteBleiben' => count($s['dokumenteBleiben']),
            'paperless' => $paperless,
        ];
    }

    /**
     * @return string Kennung des Löschprotokolls
     * @throws Forbidden
     * @throws NotFound
     * @throws Error paperless nicht erreichbar (dann ist nichts gelöscht)
     */
    public function loeschen(string $personId): string
    {
        if (!$this->user->isAdmin()) {
            throw new Forbidden('Nur Administrator:innen können Akten zur Löschung freigeben.');
        }

        $p = $this->person($personId);

        if (!$this->faellig($p)) {
            throw new Forbidden('Die Akte ist nicht beendet oder ihre Aufbewahrungsfrist läuft noch'
                . ($p->get('aufbewahrungBis') ? ' bis ' . date('d.m.Y', strtotime($p->get('aufbewahrungBis'))) : '') . '.');
        }

        $paperless = $p->get('paperlessTagId') && $this->paperless->isEnabled() ? $this->paperlessLoeschen($p) : 'nicht verbunden';
        $s = $this->sammeln($p);
        $rb = $this->entityManager->getRDBRepository('Case')
            ->where(['betreuterId' => $p->getId(), 'vorgangsart' => AbrechnungService::VORGANGSART])->order('betreuungEnde', 'DESC')->findOne();
        $protokoll = [
            'name' => 'Akte ' . ($p->get('aktennummer') ?: '–'),
            'aktennummer' => $p->get('aktennummer'),
            'aktenzeichen' => $p->get('aktenzeichen'),
            'betreuungsgericht' => $p->get('betreuungsgerichtId')
                ? $this->entityManager->getEntityById('Account', $p->get('betreuungsgerichtId'))?->get('name') : null,
            'status' => $p->get('status'),
            'betreuungBeginn' => $rb?->get('betreuungBeginn') ?: $p->get('bestellungsdatum'),
            'betreuungEnde' => $rb?->get('betreuungEnde') ?: ($p->get('status') === 'Verstorben' ? $p->get('sterbedatum') : null),
            'aufbewahrungBis' => $p->get('aufbewahrungBis'),
            'umfang' => implode("\n", array_merge(
                array_map(fn ($typ) => self::ARTEN[$typ] . ': ' . count($s['ids'][$typ]), array_keys(array_filter($s['ids']))),
                $s['dokumenteBleiben'] ? ['Dokumente anderer Personen (nur Verknüpfung gelöst): ' . count($s['dokumenteBleiben'])] : [])),
            'paperless' => $paperless,
        ];

        $dateien = [];
        $protokollId = $this->entityManager->getTransactionManager()->run(function () use ($s, $protokoll, &$dateien) {
            $dateien = $this->datenbankLoeschen($s);

            return $this->entityManager->createEntity('BetreuungLoeschung', $protokoll)->getId();
        });

        // Dateien erst nach erfolgreicher Transaktion – ein Rollback brächte sie nicht zurück
        foreach ($dateien as $att) {
            $this->dateiLoeschen($att);
        }

        return $protokollId;
    }

    /**
     * paperless: Dokumente mit dem Tag der Person löschen, außer sie tragen auch den Tag einer anderen Person – dort nur
     * den Tag entfernen.
     *
     * @param list<array{id: int, tags: list<int>}> $dokumente
     * @param list<int> $andereTags Tags der übrigen betreuten Personen
     * @return array{loeschen: list<int>, tagEntfernen: list<int>}
     */
    public static function paperlessPlan(array $dokumente, int $tag, array $andereTags): array
    {
        $plan = ['loeschen' => [], 'tagEntfernen' => []];

        foreach ($dokumente as $d) {
            if (in_array($tag, $d['tags'], true)) {
                $plan[array_intersect($d['tags'], $andereTags) ? 'tagEntfernen' : 'loeschen'][] = (int) $d['id'];
            }
        }

        return $plan;
    }

    private function person(string $id): Entity
    {
        return $this->entityManager->getEntityById('Betreuter', $id) ?? throw new NotFound();
    }

    private function faellig(Entity $p): bool
    {
        return Betreuungsende::beendet($p->get('status')) && $p->get('aufbewahrungBis') && $p->get('aufbewahrungBis') < date('Y-m-d');
    }

    /**
     * @return array{ids: array<string, list<string>>, kontakte: array<string, Entity>, dokumenteBleiben: list<string>,
     *     emailAdressen: list<string>, telefonnummern: list<string>}
     */
    private function sammeln(Entity $p): array
    {
        $id = $p->getId();
        $ids = array_fill_keys(array_keys(self::ARTEN), []);
        $finde = fn (string $typ, array $wo) => array_map(fn ($e) => $e->getId(),
            iterator_to_array($this->entityManager->getRDBRepository($typ)->select(['id'])->where($wo)->find()));
        $ids['Betreuter'] = [$id];
        $ids['BetreuungVermoegen'] = $finde('BetreuungVermoegen', ['betreuterId' => $id]);
        $ids['Case'] = $finde('Case', ['betreuterId' => $id]);
        $eltern = ['OR' => [['parentType' => 'Betreuter', 'parentId' => $id], ...($ids['Case'] ? [['parentType' => 'Case', 'parentId' => $ids['Case']]] : [])]];

        foreach (self::AN_DER_PERSON as $typ) {
            $wo = ['betreuterId' => $id];

            if (in_array($typ, ['BetreuungBuchung', 'BetreuungVermoegensstand'], true) && $ids['BetreuungVermoegen']) {
                $wo = ['OR' => [$wo, ['postenId' => $ids['BetreuungVermoegen']]]];
            }

            if ($typ === 'Task') {
                $wo = ['OR' => [$wo, $eltern]];
            }

            $ids[$typ] = array_values(array_unique([...$ids[$typ], ...$finde($typ, $wo)]));
        }

        foreach (['Meeting', 'Call'] as $typ) {
            $ids[$typ] = $finde($typ, $eltern);
        }

        $ids['Email'] = $finde('Email', ['OR' => [$eltern, ['betreuterId' => $id]]]);

        // Dokumente: nur dieser Person → löschen, sonst nur die Verknüpfung lösen
        $dokumenteBleiben = [];

        foreach ($this->entityManager->getRDBRepository('Betreuter')->getRelation($p, 'dokumente')->select(['id', 'fileId'])->find() as $d) {
            $andere = $this->entityManager->getRDBRepository('BetreuterDokument')
                ->where(['documentId' => $d->getId(), 'betreuterId!=' => $id, 'deleted' => false])->findOne();

            if ($andere) {
                $dokumenteBleiben[] = $d->getId();

                continue;
            }

            $ids['Document'][] = $d->getId();
            $d->get('fileId') && $ids['Attachment'][] = $d->get('fileId');
        }

        // Kontaktpersonen ohne Rolle in einer anderen Akte und ohne Institution
        $kontakte = [];

        foreach ($this->entityManager->getRDBRepository('Betreuter')->getRelation($p, 'kontakte')->find() as $c) {
            $anderswo = $this->entityManager->getRDBRepository('BetreuterKontakt')
                ->where(['contactId' => $c->getId(), 'betreuterId!=' => $id, 'deleted' => false])->findOne();

            if (!$anderswo && !$c->get('accountId')) {
                $kontakte[$c->getId()] = $c;
                $ids['Contact'][] = $c->getId();
            }
        }

        $alle = array_merge(...array_values($ids));
        $ids['Note'] = $finde('Note', ['OR' => [['parentId' => $alle], ['relatedId' => $alle], ['superParentId' => $id]]]);
        $mitNotizen = [...$alle, ...$ids['Note']];
        $ids['Attachment'] = array_values(array_unique([...$ids['Attachment'],
            ...$finde('Attachment', ['OR' => [['parentId' => $mitNotizen], ['relatedId' => $mitNotizen]]])]));

        $personen = [...$ids['Betreuter'], ...$ids['Contact']];
        $spalte = fn (string $typ, string $feld) => array_values(array_unique(array_map(fn ($e) => $e->get($feld),
            iterator_to_array($this->entityManager->getRDBRepository($typ)->where(['entityId' => $personen])->find()))));

        return ['ids' => $ids, 'kontakte' => $kontakte, 'dokumenteBleiben' => $dokumenteBleiben,
            'emailAdressen' => $spalte('EntityEmailAddress', 'emailAddressId'), 'telefonnummern' => $spalte('EntityPhoneNumber', 'phoneNumberId')];
    }

    /**
     * @param array<string, mixed> $s aus sammeln()
     * @return list<Attachment> Anhänge, deren Dateien noch zu löschen sind
     */
    private function datenbankLoeschen(array $s): array
    {
        $em = $this->entityManager;
        $dateien = [];
        $personId = $s['ids']['Betreuter'][0];

        foreach ($s['dokumenteBleiben'] as $docId) {
            $this->weg('BetreuterDokument', ['documentId' => $docId, 'betreuterId' => $personId]);
        }

        foreach (self::ARTEN as $typ => $_) {
            if (!$s['ids'][$typ]) {
                continue;
            }

            // Zwischentabellen (Mehrfachverknüpfungen) dieser Einträge
            foreach ($em->getDefs()->getEntity($typ)->getRelationList() as $rel) {
                if ($rel->isManyToMany() && $rel->hasRelationshipName() && $rel->hasMidKey()) {
                    $this->weg(ucfirst($rel->getRelationshipName()), [$rel->getMidKey() => $s['ids'][$typ]]);
                }
            }

            foreach ($s['ids'][$typ] as $id) {
                if ($typ === 'Attachment') {
                    $att = $em->getRDBRepository('Attachment')->getById($id);
                    $att instanceof Attachment && $dateien[] = $att;
                }

                $em->getRDBRepository($typ)->deleteFromDb($id);
            }
        }

        $alle = array_merge(...array_values($s['ids']));

        foreach (['Notification' => 'relatedId', 'Subscription' => 'entityId', 'ActionHistoryRecord' => 'targetId'] as $typ => $feld) {
            $this->weg($typ, [$feld => $alle]);
        }

        foreach ($s['emailAdressen'] as $adresse) {
            !$em->getRDBRepository('EntityEmailAddress')->where(['emailAddressId' => $adresse])->findOne()
                && !$em->getRDBRepository('EmailEmailAddress')->where(['emailAddressId' => $adresse])->findOne()
                && !$em->getRDBRepository('Email')->where(['fromEmailAddressId' => $adresse])->findOne()
                && $em->getRDBRepository('EmailAddress')->deleteFromDb($adresse);
        }

        foreach ($s['telefonnummern'] as $nummer) {
            !$em->getRDBRepository('EntityPhoneNumber')->where(['phoneNumberId' => $nummer])->findOne()
                && $em->getRDBRepository('PhoneNumber')->deleteFromDb($nummer);
        }

        return $dateien;
    }

    /** @param array<string, mixed> $wo */
    private function weg(string $typ, array $wo): void
    {
        if (!$this->entityManager->hasRepository($typ) || array_filter($wo, fn ($w) => $w === [])) {
            return;
        }

        $this->entityManager->getQueryExecutor()->execute(
            $this->entityManager->getQueryBuilder()->delete()->from($typ)->where($wo)->build());
    }

    private function dateiLoeschen(Attachment $att): void
    {
        // Kopien (z. B. weitergeleitete Anhänge) teilen die Datei über sourceId – dann bleibt sie
        $geteilt = $this->entityManager->getRDBRepository('Attachment')
            ->where(['OR' => [['sourceId' => $att->getSourceId()], ['id' => $att->getSourceId()]], 'id!=' => $att->getId()])->findOne();

        if (!$geteilt && $this->fileStorage->exists($att)) {
            $this->fileStorage->unlink($att);
        }
    }

    /**
     * @return array{loeschen: list<int>, tagEntfernen: list<int>, papierkorb: list<int>}
     * @throws Error
     */
    private function paperlessPlanFuer(Entity $p): array
    {
        $tag = (int) $p->get('paperlessTagId');
        $andere = array_map('intval', array_filter(array_map(fn ($e) => $e->get('paperlessTagId'), iterator_to_array(
            $this->entityManager->getRDBRepository('Betreuter')->select(['id', 'paperlessTagId'])
                ->where(['id!=' => $p->getId(), 'paperlessTagId!=' => null])->find()))));
        $liste = fn (array $roh) => array_map(fn ($d) => ['id' => (int) $d['id'], 'tags' => array_map('intval', $d['tags'] ?? [])], $roh);
        $plan = self::paperlessPlan($liste($this->paperless->all('documents/', ['tags__id__all' => $tag, 'fields' => 'id,tags'])), $tag, $andere);
        // schon im Papierkorb (z. B. von Hand oder aus einem abgebrochenen Versuch) – nach derselben Regel
        $plan['papierkorb'] = self::paperlessPlan($liste($this->paperless->all('trash/')), $tag, $andere)['loeschen'];

        return $plan;
    }

    /** @throws Error */
    private function paperlessLoeschen(Entity $p): string
    {
        $tag = (int) $p->get('paperlessTagId');
        $plan = $this->paperlessPlanFuer($p);

        if ($plan['tagEntfernen']) {
            $this->paperless->json('POST', 'documents/bulk_edit/', [], ['documents' => $plan['tagEntfernen'], 'method' => 'remove_tag',
                'parameters' => ['tag' => $tag]]);
        }

        // einzeln: sofort im Papierkorb (das Sammel-Löschen läuft im Hintergrund), dann den Papierkorb dafür leeren
        foreach ($plan['loeschen'] as $dokId) {
            $this->paperless->json('DELETE', "documents/$dokId/");
        }

        $papierkorb = array_values(array_unique([...$plan['loeschen'], ...$plan['papierkorb']]));

        if ($papierkorb) {
            $this->paperless->json('POST', 'trash/', [], ['documents' => $papierkorb, 'action' => 'empty']);
        }

        $this->paperless->json('DELETE', "tags/$tag/");

        return 'Dokumente gelöscht: ' . count($papierkorb) . "\nTag entfernt (Dokumente anderer Personen): "
            . count($plan['tagEntfernen']) . "\nTag der Person gelöscht";
    }
}
