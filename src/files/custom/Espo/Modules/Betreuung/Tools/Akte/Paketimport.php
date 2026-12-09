<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Akte;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Conflict;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\FileStorage\Manager as FileStorage;
use Espo\Core\Utils\Metadata;
use Espo\Core\Utils\Util;
use Espo\Entities\Attachment;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\ORM\EntityManager;
use Espo\Core\ORM\Repository\Option\SaveOption;
use Throwable;
use ZipArchive;

/**
 * Übergabepaket wieder einspielen (Plan 2c.9): Vorschau, dann immer eine **neue** Akte mit neuen Kennungen. Verweise
 * innerhalb des Pakets werden auf die neuen Kennungen umgestellt; Verweise nach außen bleiben nur, wenn das Ziel hier
 * existiert. Beteiligte: vorhandener Adressbuch-Eintrag (Wahl je Beteiligtem, Vorschlag aus Name und Ort bzw. E-Mail)
 * oder neu aus den Stammdaten des Pakets. Gespeichert wird ohne Hooks, damit Automatiken (Standardvorgänge, Fristen,
 * Aufgaben aus dem Stammblatt) nichts doppelt anlegen – die Aufgaben kommen aus dem Paket, offene an die einspielende
 * Person. Alles in einer Transaktion; Dokumentdateien eines Fehlschlags werden wieder gelöscht.
 */
class Paketimport
{
    /** Formatkennung in paket.json; Pakete ohne diese Datei (vor 1.36.0) gelten als 0 – Kontakte dort ohne Typ = Termin. */
    public const FORMAT = 1;

    /** Datei im Paket => Objekt; vermoegen enthält je Posten staende und buchungen */
    private const BEREICHE = ['merkmale' => 'BetreuungMerkmal', 'angaben' => 'BetreuungAngabe', 'ziele' => 'BetreuungZiel',
        'zahlungen' => 'BetreuungZahlung', 'vermoegen' => 'BetreuungVermoegen', 'genehmigungen' => 'BetreuungGenehmigung',
        'vorgaenge' => 'Case', 'aufgaben' => 'Task', 'kontakte' => 'Meeting', 'dokumente' => 'Document'];

    /** nie übernehmen: neu vergeben, Zuständigkeit, Verweise auf paperless der Herkunft (dazu alle Zählerfelder) */
    private const WEG = ['id', 'deleted', 'createdAt', 'modifiedAt', 'createdById', 'createdByName', 'modifiedById', 'modifiedByName',
        'assignedUserId', 'assignedUserName', 'teamsIds', 'teamsNames', 'paperlessTagId', 'paperlessId', 'paperlessDateiId',
        'fileId', 'fileName', 'betreuteIds', 'betreuteNames', 'versionNumber'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Acl $acl,
        private User $user,
        private Beteiligte $beteiligte,
        private FileStorage $fileStorage,
    ) {}

    /**
     * @return array{format: int, person: array<string, mixed>, anzahl: array<string, int>, doppelt: list<array{id: string, name: string}>,
     *     beteiligte: list<array<string, mixed>>, hinweise: list<string>}
     * @throws BadRequest
     */
    public function vorschau(string $pfad): array
    {
        $paket = $this->lesen($pfad);
        $p = $paket['person'];
        $anzahl = array_map('count', array_intersect_key($paket, self::BEREICHE));
        $anzahl['dokumentdateien'] = count(array_filter($paket['dokumente'], fn ($d) => !empty($d['datei'])));
        $hinweise = [];

        if ($anzahl['dokumente'] > $anzahl['dokumentdateien']) {
            $hinweise[] = ($anzahl['dokumente'] - $anzahl['dokumentdateien']) . ' Dokument(e) ohne Datei – im Paket nicht enthalten.';
        }

        return [
            'format' => $paket['format'],
            'person' => ['name' => trim(($p['firstName'] ?? '') . ' ' . ($p['lastName'] ?? '')), 'geburtsdatum' => $p['geburtsdatum'] ?? null,
                'aktennummer' => $p['aktennummer'] ?? null, 'aktenzeichen' => $p['aktenzeichen'] ?? null, 'status' => $p['status'] ?? null],
            'anzahl' => $anzahl,
            'doppelt' => $this->doppelte($p),
            'beteiligte' => array_map(fn ($b) => [
                'alteId' => $b['id'], 'typ' => $b['typ'], 'name' => $b['name'], 'rolle' => $b['rolle'] ?? '',
                'ort' => $this->ort($b['typ'], $b['stammdaten'] ?? []), 'vorschlag' => $this->vorschlag($b),
            ], $this->beteiligtenListe($paket)),
            'hinweise' => $hinweise,
        ];
    }

    /**
     * @param array<string, string> $wahl alte Kennung des Beteiligten => vorhandene Kennung oder 'neu'; fehlt sie, gilt der Vorschlag
     * @return string Kennung der neuen Akte
     * @throws BadRequest
     * @throws Conflict
     * @throws Forbidden
     */
    public function einspielen(string $pfad, array $wahl, bool $trotzDoppelt): string
    {
        if (!$this->acl->checkScope('Betreuter', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        $paket = $this->lesen($pfad);

        if (!$trotzDoppelt && $this->doppelte($paket['person'])) {
            throw new Conflict('Diese Person gibt es schon. Bitte in der Vorschau bestätigen, dass trotzdem eine neue Akte entstehen soll.');
        }

        $dateien = [];

        try {
            return $this->entityManager->getTransactionManager()->run(function () use ($paket, $wahl, &$dateien) {
                return $this->anlegen($paket, $wahl, $dateien);
            });
        } catch (Throwable $e) {
            foreach ($dateien as $att) {
                $this->fileStorage->exists($att) && $this->fileStorage->unlink($att);
            }

            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $paket
     * @param array<string, string> $wahl
     * @param list<Attachment> $dateien angelegte Dateien (für das Aufräumen nach einem Fehlschlag)
     */
    private function anlegen(array $paket, array $wahl, array &$dateien): string
    {
        // 1. neue Kennungen für alles im Paket, Beteiligte auf gewählte bzw. neue Adressbuch-Einträge
        $karte = [$paket['person']['id'] => Util::generateId()];

        foreach (array_keys(self::BEREICHE) as $bereich) {
            foreach ($paket[$bereich] as $e) {
                $karte[$e['id']] = Util::generateId();

                foreach ([...($e['staende'] ?? []), ...($e['buchungen'] ?? [])] as $u) {
                    $karte[$u['id']] = Util::generateId();
                }
            }
        }

        $beteiligte = $this->beteiligtenListe($paket);

        foreach ($beteiligte as $b) {
            $ziel = $wahl[$b['id']] ?? ($this->vorschlag($b)['id'] ?? 'neu');
            $vorhanden = $ziel !== 'neu' ? $this->entityManager->getEntityById($b['typ'], $ziel) : null;
            $karte[$b['id']] = $vorhanden && $this->acl->checkEntityRead($vorhanden) ? $vorhanden->getId() : $this->adresseNeu($b);
        }

        // 2. anlegen: zuerst die Person, dann die Bereiche (Kennungen stehen schon fest, die Reihenfolge ist egal)
        $neuId = $this->speichern('Betreuter', $paket['person'], $karte);
        $person = $this->entityManager->getEntityById('Betreuter', $neuId);

        foreach (self::BEREICHE as $bereich => $typ) {
            foreach ($paket[$bereich] as $i => $e) {
                $extra = [];
                unset($e['staende'], $e['buchungen'], $e['datei']);

                if ($bereich === 'kontakte') {
                    $typ = in_array($e['typ'] ?? '', ['Meeting', 'Call'], true) ? $e['typ'] : 'Meeting';
                    unset($e['typ']);
                }

                if ($bereich === 'dokumente') {
                    $extra = ['fileId' => $this->datei($paket['zip'], $paket[$bereich][$i], $dateien)];
                }

                $id = $this->speichern($typ, $e, $karte, $extra);

                // Mehrfachverknüpfungen schreibt das Speichern ohne Hooks nicht mit
                if ($bereich === 'dokumente') {
                    $this->entityManager->getRDBRepository('Betreuter')->getRelation($person, 'dokumente')->relateById($id);
                }

                foreach ($paket[$bereich][$i]['staende'] ?? [] as $u) {
                    $this->speichern('BetreuungVermoegensstand', $u, $karte);
                }

                foreach ($paket[$bereich][$i]['buchungen'] ?? [] as $u) {
                    $this->speichern('BetreuungBuchung', $u, $karte);
                }
            }
        }

        // 3. Rollen in der Akte (nach den Dokumenten, wegen der Nachweise)

        foreach ($beteiligte as $b) {
            if (($b['rolle'] ?? null) === null || !empty($b['nurVerweis'])) {
                continue;
            }

            $this->beteiligte->setzen($person, $b['typ'], $karte[$b['id']], [
                ...array_intersect_key($b, array_flip(['rolle', 'zusatz', 'aktenzeichen', 'notfallkontakt', 'informiertAm', 'rueckmeldungAm', 'seit', 'bis'])),
                'nachweiseIds' => array_values(array_filter(array_map(fn ($n) => $karte[$n['id'] ?? ''] ?? null, $b['nachweise'] ?? []))),
            ]);
        }

        return $neuId;
    }

    /**
     * Ein Datensatz mit umgestellten Kennungen, ohne Hooks. Verweise (belongsTo, parent) auf etwas, das es hier nicht
     * gibt, werden geleert.
     *
     * @param array<string, mixed> $daten
     * @param array<string, string> $karte alte => neue Kennung
     * @param array<string, mixed> $extra Werte, die nicht aus dem Paket kommen (Datei eines Dokuments)
     */
    private function speichern(string $typ, array $daten, array $karte, array $extra = []): string
    {
        $neuId = $karte[$daten['id']];
        $zaehler = array_keys(array_filter((array) $this->metadata->get(['entityDefs', $typ, 'fields']),
            fn ($f) => ($f['type'] ?? '') === 'autoincrement'));
        $werte = $this->umstellen(array_diff_key($daten, array_flip([...self::WEG, ...$zaehler])), $karte);
        $neu = array_flip($karte);

        foreach ((array) $this->metadata->get(['entityDefs', $typ, 'links']) as $link => $defs) {
            $attr = $link . 'Id';

            if (($defs['type'] ?? '') === 'belongsTo' && !empty($werte[$attr]) && !isset($neu[$werte[$attr]])
                && !$this->entityManager->getEntityById($defs['entity'], $werte[$attr])) {
                $werte[$attr] = null;
            }

            if (($defs['type'] ?? '') === 'belongsToParent' && !empty($werte[$link . 'Id']) && !isset($neu[$werte[$link . 'Id']])
                && !(($werte[$link . 'Type'] ?? null) && $this->entityManager->getEntityById($werte[$link . 'Type'], $werte[$link . 'Id']))) {
                $werte[$link . 'Id'] = null;
                $werte[$link . 'Type'] = null;
            }
        }

        $e = $this->entityManager->getNewEntity($typ);

        foreach ([...$werte, ...$extra] as $attr => $wert) {
            $e->hasAttribute($attr) && $wert !== null && $e->set($attr, $wert);
        }

        $e->set('id', $neuId);
        $e->hasAttribute('assignedUserId') && $e->set('assignedUserId', $this->user->getId());
        $this->entityManager->saveEntity($e, [SaveOption::SKIP_HOOKS => true, SaveOption::SILENT => true]);

        return $neuId;
    }

    /**
     * Kennungen aus dem Paket in allen Werten ersetzen – auch in JSON-Feldern und Texten (Kennungen sind 17 Zeichen
     * zufällig, Verwechslung mit anderem Text praktisch ausgeschlossen).
     *
     * @param array<string, string> $karte
     */
    private function umstellen(mixed $wert, array $karte): mixed
    {
        return match (true) {
            is_array($wert) => array_map(fn ($w) => $this->umstellen($w, $karte), $wert),
            is_object($wert) => (object) $this->umstellen((array) $wert, $karte),
            is_string($wert) => strtr($wert, $karte),
            default => $wert,
        };
    }

    /**
     * @param array<string, mixed> $dok Eintrag aus dokumente.json
     * @param list<Attachment> $dateien
     */
    private function datei(ZipArchive $zip, array $dok, array &$dateien): ?string
    {
        $inhalt = !empty($dok['datei']) ? $zip->getFromName($dok['datei']) : false;

        if ($inhalt === false || $inhalt === '') {
            return null;
        }

        $name = basename((string) $dok['datei']);
        $typ = (new \finfo(FILEINFO_MIME_TYPE))->buffer($inhalt) ?: 'application/octet-stream';
        /** @var Attachment $att */
        $att = $this->entityManager->getNewEntity('Attachment');
        $att->set(['name' => $name, 'type' => $typ, 'role' => 'Attachment', 'relatedType' => 'Document', 'field' => 'file', 'contents' => $inhalt]);
        $this->entityManager->saveEntity($att);
        $dateien[] = $att;

        return $att->getId();
    }

    /** @param array<string, mixed> $b Beteiligter aus dem Paket */
    private function adresseNeu(array $b): string
    {
        if (!$this->acl->checkScope($b['typ'], Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, ' . $b['name'] . ' im Adressbuch anzulegen.');
        }

        $werte = array_diff_key((array) ($b['stammdaten'] ?? []), array_flip([...self::WEG, 'betreuteIds', 'betreuteNames']));
        $werte = array_filter($werte, fn ($w, $k) => !str_ends_with($k, 'Id') && !str_ends_with($k, 'Ids') && !str_ends_with($k, 'Names'),
            ARRAY_FILTER_USE_BOTH);

        if (!$werte) {
            $werte = $b['typ'] === 'Contact' ? ['lastName' => $b['name']] : ['name' => $b['name']];
        }

        $e = $this->entityManager->getNewEntity($b['typ']);

        foreach ($werte as $attr => $wert) {
            $e->hasAttribute($attr) && $wert !== null && $e->set($attr, $wert);
        }

        $e->set('assignedUserId', $this->user->getId());
        $this->entityManager->saveEntity($e);

        return $e->getId();
    }

    /**
     * Beteiligte des Pakets, dazu das Betreuungsgericht, wenn es dort nicht als Beteiligter steht (nurVerweis).
     *
     * @param array<string, mixed> $paket
     * @return list<array<string, mixed>>
     */
    private function beteiligtenListe(array $paket): array
    {
        $liste = $paket['beteiligte'];
        $gericht = $paket['person']['betreuungsgerichtId'] ?? null;

        if ($gericht && !in_array($gericht, array_column($liste, 'id'), true)) {
            $liste[] = ['typ' => 'Account', 'id' => $gericht, 'name' => (string) ($paket['person']['betreuungsgerichtName'] ?? 'Betreuungsgericht'),
                'rolle' => 'Betreuungsgericht', 'stammdaten' => null, 'nurVerweis' => true];
        }

        return $liste;
    }

    /**
     * Vorschlag aus dem Adressbuch: dieselbe Kennung mit demselben Namen (Paket aus dieser Instanz), sonst gleicher Name
     * und – soweit beide angegeben – gleicher Ort bzw. gleiche E-Mail.
     *
     * @param array<string, mixed> $b
     * @return array{id: string, name: string}|null
     */
    private function vorschlag(array $b): ?array
    {
        $typ = $b['typ'];
        $name = trim((string) $b['name']);
        $gleich = $this->entityManager->getEntityById($typ, $b['id']);

        if ($gleich && mb_strtolower(trim((string) $gleich->get('name'))) === mb_strtolower($name) && $this->acl->checkEntityRead($gleich)) {
            return ['id' => $gleich->getId(), 'name' => (string) $gleich->get('name')];
        }

        $s = (array) ($b['stammdaten'] ?? []);
        $wo = $typ === 'Contact' && isset($s['lastName'])
            ? ['firstName' => (string) ($s['firstName'] ?? ''), 'lastName' => (string) $s['lastName']]
            : ['name' => $name];
        $ort = mb_strtolower($this->ort($typ, $s));
        $mail = mb_strtolower((string) ($s['emailAddress'] ?? ''));

        foreach ($this->entityManager->getRDBRepository($typ)->where($wo)->limit(0, 20)->find() as $e) {
            $eOrt = mb_strtolower($this->ort($typ, $e->getValueMap()));
            $eMail = mb_strtolower((string) $e->get('emailAddress'));

            if ($this->acl->checkEntityRead($e) && ($ort === '' || $eOrt === '' || $ort === $eOrt || ($mail !== '' && $mail === $eMail))) {
                return ['id' => $e->getId(), 'name' => (string) $e->get('name')];
            }
        }

        return null;
    }

    private function ort(string $typ, array|object $s): string
    {
        $s = (array) $s;

        return trim((string) ($typ === 'Contact' ? ($s['addressCity'] ?? '') : ($s['billingAddressCity'] ?? '')));
    }

    /**
     * Akten mit gleichem Namen und Geburtsdatum oder gleichem Aktenzeichen.
     *
     * @param array<string, mixed> $p
     * @return list<array{id: string, name: string}>
     */
    private function doppelte(array $p): array
    {
        $oder = [];

        if (!empty($p['lastName'])) {
            $oder[] = ['firstName' => (string) ($p['firstName'] ?? ''), 'lastName' => $p['lastName'], 'geburtsdatum' => $p['geburtsdatum'] ?? null];
        }

        if (!empty($p['aktenzeichen'])) {
            $oder[] = ['aktenzeichen' => $p['aktenzeichen']];
        }

        if (!$oder) {
            return [];
        }

        return array_values(array_map(fn ($e) => ['id' => $e->getId(), 'name' => (string) $e->get('name')],
            iterator_to_array($this->entityManager->getRDBRepository('Betreuter')->where(['OR' => $oder])->limit(0, 10)->find())));
    }

    /**
     * @return array<string, mixed> Bereiche als Listen, dazu person, beteiligte, format und das geöffnete zip
     * @throws BadRequest
     */
    private function lesen(string $pfad): array
    {
        $zip = new ZipArchive();

        if ($zip->open($pfad, ZipArchive::RDONLY) !== true) {
            throw new BadRequest('Die Datei ist kein Übergabepaket (keine ZIP-Datei).');
        }

        $json = fn (string $name) => json_decode((string) $zip->getFromName('daten/' . $name . '.json'), true);
        $person = $json('person');

        if (!is_array($person) || empty($person['id'])) {
            throw new BadRequest('Die Datei ist kein Übergabepaket (daten/person.json fehlt).');
        }

        $format = (int) (json_decode((string) $zip->getFromName('paket.json'), true)['format'] ?? 0);

        if ($format > self::FORMAT) {
            throw new BadRequest('Das Paket stammt aus einer neueren Version der Erweiterung. Bitte zuerst aktualisieren.');
        }

        $paket = ['zip' => $zip, 'format' => $format, 'person' => $person, 'beteiligte' => array_values(array_filter((array) $json('beteiligte'),
            fn ($b) => is_array($b) && in_array($b['typ'] ?? '', array_keys(Beteiligte::LINKS), true) && !empty($b['id'])))];

        foreach (array_keys(self::BEREICHE) as $bereich) {
            $paket[$bereich] = array_values(array_filter((array) $json($bereich), fn ($e) => is_array($e) && !empty($e['id'])));
        }

        return $paket;
    }
}
