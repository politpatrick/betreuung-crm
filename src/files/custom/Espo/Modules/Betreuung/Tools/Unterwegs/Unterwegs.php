<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Unterwegs;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Acl;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Core\Utils\Config;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Angaben\Angaben;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Fristen\PersonFristen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Unterwegs (Plan 2c.12): schlanke Daten für die Handy-Seite beim Hausbesuch – Personensuche, das Wichtigste zur Person
 * (Anschrift mit Kartenlink, Telefon, Notfallkontakte, Hausarzt/Pflegedienst/Einrichtung, Gesundheit, offene Aufgaben)
 * und Kontakt erfassen als abgehaltenen Termin (zählt als persönlicher Kontakt).
 */
class Unterwegs
{
    private const BEENDET = ['Aufgehoben', 'Abgegeben', 'Verstorben', 'Archiviert'];
    private const WICHTIGE_ROLLEN = ['hausarzt', 'facharzt', 'pflegedienst', 'einrichtung', 'krankenkasse', 'hausnotruf', 'vermieter'];

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
        private Config $config,
        private Beteiligte $beteiligte,
        private Angaben $angaben,
        private PersonFristen $fristen,
    ) {}

    /**
     * Ohne Suchbegriff die eigenen laufenden Akten (ohne eigene: alle lesbaren, z. B. für die Vertretung), die mit dem
     * längsten Abstand zum letzten Kontakt zuerst.
     *
     * @return list<array{id: string, name: string, aktenzeichen: string, ort: string, letzterKontakt: ?string, tage: ?int}>
     */
    public function suche(string $q, bool $nurEigene = true): array
    {
        $woerter = array_values(array_filter(preg_split('/\s+/u', trim($q)) ?: []));
        $where = ['status!=' => self::BEENDET];

        if (!$woerter && $nurEigene) {
            $where['assignedUserId'] = $this->user->getId();
        }

        foreach ($woerter as $i => $w) {
            $where['AND'][] = ['OR' => [['firstName*' => "%$w%"], ['lastName*' => "%$w%"], ['aktenzeichen*' => "%$w%"]]];
        }

        $treffer = $this->entityManager->getRDBRepository('Betreuter')->where($where)
            ->order([['letzterKontakt', 'ASC'], ['lastName', 'ASC']])->limit(0, 60)->find();
        $liste = [];

        foreach ($treffer as $p) {
            $this->acl->checkEntityRead($p) && $liste[] = ['id' => $p->getId(), 'name' => (string) $p->get('name'),
                'aktenzeichen' => (string) $p->get('aktenzeichen'), 'ort' => (string) $p->get('addressCity'),
                'letzterKontakt' => $p->get('letzterKontakt'), 'tage' => $this->tage($p->get('letzterKontakt'))];
        }

        return !$liste && !$woerter && $nurEigene ? $this->suche('', false) : array_slice($liste, 0, 30);
    }

    /** @return array<string, mixed> */
    public function person(string $id): array
    {
        $p = $this->lesbar($id);
        $strasse = trim((string) $p->get('addressStreet'));
        $ort = trim($p->get('addressPostalCode') . ' ' . $p->get('addressCity'));
        $beteiligte = array_filter($this->beteiligte->liste($p->getId()), fn ($z) => $z['aktiv']);
        $wichtig = array_intersect_key($this->beteiligte->rollen(), array_flip(self::WICHTIGE_ROLLEN));
        $angaben = $this->angaben->liste($p->getId());
        $rolle = fn ($z) => $z['rolle'] . ($z['zusatz'] !== '' ? ' (' . $z['zusatz'] . ')' : '');

        return [
            'id' => $p->getId(),
            'name' => (string) $p->get('name'),
            'aktenzeichen' => (string) $p->get('aktenzeichen'),
            'anschrift' => trim($strasse . "\n" . $ort),
            'karte' => $strasse . $ort !== '' ? 'https://www.openstreetmap.org/search?query=' . rawurlencode(trim($strasse . ', ' . $ort, ', ')) : '',
            'telefon' => (string) $p->get('phoneNumber'),
            'email' => (string) $p->get('emailAddress'),
            'letzterKontakt' => $p->get('letzterKontakt'),
            'letzterKontaktTage' => $this->tage($p->get('letzterKontakt')),
            'notfall' => array_values(array_map(fn ($z) => ['name' => $z['name'], 'rolle' => $rolle($z), 'telefon' => $z['telefon']],
                array_filter($beteiligte, fn ($z) => $z['notfallkontakt']))),
            'rollen' => array_values(array_map(fn ($z) => ['rolle' => $rolle($z), 'name' => $z['name'], 'telefon' => $z['telefon']],
                array_filter($beteiligte, fn ($z) => in_array($z['rolle'], $wichtig, true)))),
            'gesundheit' => [
                'notfallDiagnosen' => array_values(array_column(array_filter($angaben['diagnose'] ?? [], fn ($a) => $a['notfall']), 'anzeige')),
                'allergien' => array_column($angaben['allergie'] ?? [], 'anzeige'),
                'medikamente' => array_column($angaben['medikament'] ?? [], 'anzeige'),
            ],
            'aufgaben' => array_slice(array_map(fn ($a) => ['id' => $a['id'], 'name' => $a['name'], 'faellig' => $a['dateEnd'],
                'darf' => $a['canEdit']], $this->fristen->get($p->getId())->list), 0, 8),
        ];
    }

    /** Kontakt als abgehaltener Termin an der Person; gibt die Termin-ID zurück. */
    public function kontakt(string $id, stdClass $d): string
    {
        $p = $this->lesbar($id);

        if (!$this->acl->checkScope('Meeting', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        $art = trim((string) ($d->art ?? '')) ?: 'Hausbesuch';
        $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d->datum ?? '')) ? $d->datum : date('Y-m-d');
        $uhrzeit = preg_match('/^\d{2}:\d{2}$/', (string) ($d->uhrzeit ?? '')) ? $d->uhrzeit : date('H:i');
        $dauer = max(5, min(600, (int) ($d->dauer ?? 30)));
        $start = new DateTimeImmutable("$datum $uhrzeit", new DateTimeZone($this->config->get('timeZone') ?: 'UTC'));
        $utc = new DateTimeZone('UTC');

        return $this->entityManager->createEntity('Meeting', [
            'name' => $art,
            'kontaktart' => $art,
            'status' => 'Held',
            'dateStart' => $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            'dateEnd' => $start->modify("+$dauer minutes")->setTimezone($utc)->format('Y-m-d H:i:s'),
            'parentType' => 'Betreuter',
            'parentId' => $p->getId(),
            'description' => trim((string) ($d->notiz ?? '')) ?: null,
            'assignedUserId' => $this->user->getId(),
            'teamsIds' => $p->getLinkMultipleIdList('teams'),
        ])->getId();
    }

    private function lesbar(string $id): Entity
    {
        $p = $this->entityManager->getEntityById('Betreuter', $id) ?? throw new NotFound();

        return $this->acl->checkEntityRead($p) ? $p : throw new Forbidden();
    }

    private function tage(?string $datum): ?int
    {
        return $datum ? (int) (new DateTimeImmutable($datum))->diff(new DateTimeImmutable(date('Y-m-d')))->days : null;
    }
}
