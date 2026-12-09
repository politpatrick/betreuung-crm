<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Email;

use Espo\Core\Acl;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Entities\Email;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * E-Mail in der Akte (Plan 12): Zuordnung eingehender Mails zu einer betreuten Person, in dieser Reihenfolge –
 * 1. Aktenzeichen oder Aktennummer („Akte 12“) im Betreff, 2. Absender ist die Person selbst, 3. Absender ist Beteiligter
 * (Institution/Kontakt) genau einer Akte. Die erste Stufe mit Treffern entscheidet; ist sie mehrdeutig, bleibt die Mail
 * offen („E-Mails zuordnen“). Dazu Betreff und Empfängervorschläge für den Versand aus der Akte.
 */
class Zuordnung
{
    public function __construct(
        private EntityManager $entityManager,
        private Beteiligte $beteiligte,
        private Acl $acl,
    ) {}

    /** Automatisch zuordnen, wenn eindeutig; gibt die Person zurück oder null. */
    public function automatisch(Email $email): ?string
    {
        foreach ($this->stufen($email) as $treffer) {
            if ($treffer) {
                $ids = array_unique(array_column($treffer, 'personId'));

                return count($ids) === 1 ? $ids[0] : null;
            }
        }

        return null;
    }

    /**
     * Vorschläge aller Stufen (für „E-Mails zuordnen“), je Person einmal, nur lesbare.
     *
     * @return list<array{personId: string, name: string, grund: string}>
     */
    public function vorschlaege(Email $email): array
    {
        $liste = [];

        foreach ($this->stufen($email) as $treffer) {
            $stufe = [];

            foreach ($treffer as $t) {
                if (isset($liste[$t['personId']])) {
                    continue;
                }

                $p = $this->entityManager->getEntityById('Betreuter', $t['personId']);

                if ($p && $this->acl->checkEntityRead($p) && !isset($stufe[$p->getId()])) {
                    $stufe[$p->getId()] = ['personId' => $p->getId(), 'name' => (string) $p->get('name'), 'grund' => $t['grund']];
                }
            }

            uasort($stufe, fn ($a, $b) => strcmp($a['name'], $b['name']));
            $liste += $stufe;
        }

        return array_values($liste);
    }

    /** Von Hand zuordnen (optional mit Vorgang der Person). */
    public function zuordnen(Email $email, string $personId, ?string $vorgangId = null): void
    {
        $p = $this->entityManager->getEntityById('Betreuter', $personId) ?? throw new NotFound();
        $vorgang = $vorgangId ? $this->entityManager->getEntityById('Case', $vorgangId) : null;

        if (!$this->acl->checkEntityRead($p) || ($vorgang && $vorgang->get('betreuterId') !== $p->getId())) {
            throw new Forbidden();
        }

        $email->set(['betreuterId' => $p->getId(), 'vorgangId' => $vorgang?->getId(), 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
        $this->entityManager->saveEntity($email);
    }

    /**
     * Für „E-Mail schreiben“ an der Person: Betreff mit Aktenzeichen (sonst Aktennummer) – Antworten finden so zurück in
     * die Akte – und Empfänger: die Person selbst, dann die Beteiligten mit E-Mail-Adresse (aktive Rollen).
     *
     * @return array{betreff: string, empfaenger: list<array{email: string, name: string, rolle: string, eintrag: string}>}
     */
    public function versand(string $personId): array
    {
        $p = $this->entityManager->getEntityById('Betreuter', $personId) ?? throw new NotFound();
        $az = trim((string) $p->get('aktenzeichen'));
        $empfaenger = $p->get('emailAddress') ? [['email' => (string) $p->get('emailAddress'), 'name' => (string) $p->get('name'),
            'rolle' => 'betreute Person', 'eintrag' => 'Betreuter:' . $p->getId()]] : [];

        foreach ($this->beteiligte->liste($personId) as $b) {
            $b['aktiv'] && $b['email'] !== '' && $empfaenger[] = ['email' => $b['email'], 'name' => $b['name'],
                'rolle' => trim($b['rolle'] . ($b['zusatz'] !== '' ? ' (' . $b['zusatz'] . ')' : '')), 'eintrag' => $b['typ'] . ':' . $b['id']];
        }

        return ['betreff' => 'Betreuung ' . $p->get('name') . ($az !== '' ? ', Az. ' . $az : ', Akte ' . $p->get('aktennummer')), 'empfaenger' => $empfaenger];
    }

    /**
     * Treffer je Stufe.
     *
     * @return list<list<array{personId: string, grund: string}>>
     */
    private function stufen(Email $email): array
    {
        $betreff = (string) $email->get('name');
        $knapp = preg_replace('/\s+/u', '', mb_strtolower($betreff));
        $stufe1 = [];

        foreach ($this->entityManager->getRDBRepository('Betreuter')->select(['id', 'aktenzeichen'])->where(['aktenzeichen!=' => null])->find() as $p) {
            $az = preg_replace('/\s+/u', '', mb_strtolower((string) $p->get('aktenzeichen')));
            mb_strlen($az) >= 4 && str_contains($knapp, $az) && $stufe1[] = ['personId' => $p->getId(), 'grund' => 'Aktenzeichen im Betreff'];
        }

        if (preg_match('/\bAkte(?:nnummer|\s*Nr\.?)?\s*(\d{1,6})\b/iu', $betreff, $m)) {
            $p = $this->entityManager->getRDBRepository('Betreuter')->select(['id'])->where(['aktennummer' => (int) $m[1]])->findOne();
            $p && $stufe1[] = ['personId' => $p->getId(), 'grund' => 'Aktennummer im Betreff'];
        }

        $adresse = $email->getFromAddress();
        $adresseId = $adresse ? $this->entityManager->getRDBRepository('EmailAddress')->where(['lower' => mb_strtolower($adresse)])->findOne()?->getId() : null;
        $stufe2 = [];
        $stufe3 = [];

        if ($adresseId) {
            foreach ($this->entityManager->getRDBRepository('EntityEmailAddress')->where(['emailAddressId' => $adresseId])->find() as $verwendung) {
                $typ = (string) $verwendung->get('entityType');
                $id = (string) $verwendung->get('entityId');

                if ($typ === 'Betreuter') {
                    $stufe2[] = ['personId' => $id, 'grund' => 'Absender ist die Person'];
                } elseif (isset(Beteiligte::LINKS[$typ])) {
                    $name = (string) $this->entityManager->getEntityById($typ, $id)?->get('name');
                    $tabelle = $typ === 'Account' ? 'BetreuterInstitution' : 'BetreuterKontakt';
                    $schluessel = $typ === 'Account' ? 'accountId' : 'contactId';

                    foreach ($this->entityManager->getRDBRepository($tabelle)->where([$schluessel => $id, 'deleted' => false])->find() as $r) {
                        $stufe3[] = ['personId' => (string) $r->get('betreuterId'), 'grund' => "Absender ist Beteiligte:r ($name)"];
                    }
                }
            }
        }

        return [$stufe1, $stufe2, $stufe3];
    }
}
