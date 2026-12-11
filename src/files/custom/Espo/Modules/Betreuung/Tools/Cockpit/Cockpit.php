<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Cockpit;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\AclManager;
use Espo\Core\Utils\Config;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Kontakte\LetzterKontakt;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Fristen-Cockpit (Plan 5): was diese Woche zu tun ist, auf einen Blick – überfällige Aufgaben, Fälliges der nächsten
 * 14 Tage, Termine von heute bis in 7 Tagen, je aktiver Person die nächste Berichtsfrist mit Status (auch „keine“),
 * Personen ohne persönlichen Kontakt seit der Warnfrist und der Stand der E-Mails (ungelesen im eigenen Posteingang,
 * eingegangen ohne Akte). Umfang „mein“ (mir zugewiesen), „team“ (meinen Teams) oder „alle“; immer nur, was der Benutzer
 * lesen darf. E-Mails gelten immer für den Benutzer selbst.
 */
class Cockpit
{
    public const BERICHTE = ['Vermögensverzeichnis', 'Anfangsbericht', 'Jahresbericht', 'Rechnungslegung'];
    private const TAGE = 14;
    private const TERMIN_TAGE = 7;
    private const MAILS_TAGE = 90;
    private const MAILS_LISTE = 5;
    private const OFFEN = ['Completed', 'Canceled'];
    private const REIHENFOLGE = ['ueberfaellig' => 0, 'keine' => 1, 'bald' => 2, 'geplant' => 3];

    public function __construct(
        private EntityManager $entityManager,
        private AclManager $aclManager,
        private Config $config,
    ) {}

    /**
     * @param 'mein'|'team'|'alle' $umfang
     * @param string $heute JJJJ-MM-TT (Ortszeit)
     * @param ?list<string> $teile nur diese Teile berechnen (Panels); null = alle
     * @return array<string, mixed>
     */
    public function daten(User $fuer, string $umfang, string $heute, ?array $teile = null): array
    {
        $will = fn (string $teil) => $teile === null || in_array($teil, $teile, true);
        $benutzer = $this->benutzer($fuer, $umfang);
        $bis = (new DateTimeImmutable($heute))->modify('+' . self::TAGE . ' days')->format('Y-m-d');
        $monate = (int) ($this->config->get('betreuungKontaktWarnungMonate') ?: LetzterKontakt::WARNUNG_MONATE);
        $daten = ['umfang' => $umfang, 'heute' => $heute, 'kontaktMonate' => $monate];

        if ($will('ueberfaellig') || $will('bald')) {
            $daten['ueberfaellig'] = [];
            $daten['bald'] = [];

            foreach ($this->aufgaben($fuer, $benutzer, ['OR' => [['dateEndDate<=' => $bis], ['dateEnd<=' => $bis . ' 23:59:59']]]) as $z) {
                $z['faellig'] < $heute ? $daten['ueberfaellig'][] = $z : ($z['faellig'] <= $bis && $daten['bald'][] = $z);
            }
        }

        $personen = $will('berichte') || $will('ohneKontakt') ? $this->personen($fuer, $benutzer) : [];
        $will('berichte') && $daten['berichte'] = $this->berichte($fuer, $personen, $heute, $bis);
        $will('ohneKontakt') && $daten['ohneKontakt'] = $this->ohneKontakt($personen, $heute, $monate);
        $will('termine') && $daten['termine'] = $this->termine($fuer, $umfang, $benutzer, $heute);
        $will('emails') && $daten['emails'] = $this->emails($fuer);

        return $daten;
    }

    /**
     * Geplante Termine von heute bis in 7 Tagen, nach Beginn. „mein“: mir zugewiesen oder ich bin eingeladen.
     *
     * @param ?list<string> $benutzer
     * @return list<array<string, ?string>>
     */
    private function termine(User $fuer, string $umfang, ?array $benutzer, string $heute): array
    {
        $zone = new DateTimeZone($this->config->get('timeZone') ?: 'Europe/Berlin');
        $von = (new DateTimeImmutable($heute, $zone))->setTimezone(new DateTimeZone('UTC'));
        $bis = $von->modify('+' . (self::TERMIN_TAGE + 1) . ' days');
        $wer = match (true) {
            $benutzer === null => [],
            $umfang === 'mein' => ['OR' => [['assignedUserId' => $fuer->getId()], ['users.id' => $fuer->getId()]]],
            default => ['assignedUserId' => $benutzer],
        };
        $abfrage = $this->entityManager->getRDBRepository('Meeting')->distinct()
            ->where(['status' => 'Planned', 'dateStart>=' => $von->format('Y-m-d H:i:s'), 'dateStart<' => $bis->format('Y-m-d H:i:s')] + $wer)
            ->order('dateStart');
        $liste = [];

        foreach (($umfang === 'mein' ? $abfrage->leftJoin('users') : $abfrage)->find() as $m) {
            if (!$this->aclManager->checkEntityRead($fuer, $m)) {
                continue;
            }

            $beginn = (new DateTimeImmutable($m->get('dateStart'), new DateTimeZone('UTC')))->setTimezone($zone);
            $person = $m->get('parentType') === 'Betreuter';
            $person && $m->loadParentNameField('parent');
            $liste[] = ['id' => $m->getId(), 'name' => (string) $m->get('name'), 'beginn' => $beginn->format('Y-m-d H:i'),
                'ganztags' => $m->get('isAllDay') ? '1' : null, 'ort' => $m->get('ort') ?: null, 'kontaktart' => $m->get('kontaktart') ?: null,
                'personId' => $person ? $m->get('parentId') : null, 'person' => $person ? $m->get('parentName') : null];
        }

        return $liste;
    }

    /**
     * Stand der E-Mails des Benutzers: ungelesen im Posteingang (Zahl und die neuesten), eingegangen ohne Akte (90 Tage).
     *
     * @return array{ungelesen: int, liste: list<array<string, string>>, ohneAkte: int}
     */
    private function emails(User $fuer): array
    {
        if (!$this->aclManager->checkScope($fuer, 'Email', 'read')) {
            return ['ungelesen' => 0, 'liste' => [], 'ohneAkte' => 0];
        }

        $ungelesen = $this->entityManager->getRDBRepository('Email')->join('users')->where(['status' => 'Archived', 'users.id' => $fuer->getId(),
            'usersMiddle.isRead' => false, 'usersMiddle.inTrash' => false, 'usersMiddle.inArchive' => false]);
        $liste = array_map(function ($m) {
            $m->loadLinkField('betreuter');
            // Absender: Name aus „Name <adresse>“, sonst die Adresse
            $von = (string) $m->get('fromString');
            $von = preg_match('/^\s*"?(.*?)"?\s*<[^>]+>\s*$/', $von, $t) && $t[1] !== '' ? $t[1] : ($von ?: (string) $m->get('from'));

            return ['id' => $m->getId(), 'betreff' => (string) $m->get('name'), 'von' => $von, 'datum' => (string) $m->get('dateSent'),
                'personId' => (string) $m->get('betreuterId'), 'person' => (string) $m->get('betreuterName')];
        }, iterator_to_array((clone $ungelesen)->order('dateSent', 'DESC')->limit(0, self::MAILS_LISTE)->find()));
        $ohneAkte = 0;

        foreach ($this->entityManager->getRDBRepository('Email')->where(['status' => 'Archived', 'betreuterId' => null,
            'dateSent>=' => date('Y-m-d H:i:s', strtotime('-' . self::MAILS_TAGE . ' days'))])->find() as $m) {
            $this->aclManager->checkEntityRead($fuer, $m) && $ohneAkte++;
        }

        return ['ungelesen' => (clone $ungelesen)->count(), 'liste' => array_values($liste), 'ohneAkte' => $ohneAkte];
    }

    /** @return ?list<string> null = alle */
    private function benutzer(User $fuer, string $umfang): ?array
    {
        if ($umfang === 'alle') {
            return null;
        }

        if ($umfang === 'team' && $fuer->getTeamIdList()) {
            $ids = $this->entityManager->getRDBRepository('User')->select(['id'])->distinct()->join('teams')
                ->where(['teams.id' => $fuer->getTeamIdList(), 'isActive' => true])->find();

            return array_values(array_unique([$fuer->getId(), ...array_map(fn ($u) => $u->getId(), iterator_to_array($ids))]));
        }

        return [$fuer->getId()];
    }

    /**
     * Offene Aufgaben, nach Fälligkeit.
     *
     * @param ?list<string> $benutzer
     * @param array<string|int, mixed> $bedingung
     * @return list<array<string, ?string>>
     */
    private function aufgaben(User $fuer, ?array $benutzer, array $bedingung): array
    {
        $where = ['status!=' => self::OFFEN, $bedingung] + ($benutzer !== null ? ['assignedUserId' => $benutzer] : []);
        $zone = new DateTimeZone($this->config->get('timeZone') ?: 'Europe/Berlin');
        $liste = [];

        foreach ($this->entityManager->getRDBRepository('Task')->where($where)->find() as $t) {
            if (!$this->aclManager->checkEntityRead($fuer, $t)) {
                continue;
            }

            $faellig = $t->get('dateEndDate') ?: ($t->get('dateEnd')
                ? (new DateTimeImmutable($t->get('dateEnd'), new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d') : null);

            if ($faellig === null) {
                continue;
            }

            $liste[] = ['id' => $t->getId(), 'name' => (string) $t->get('name'), 'faellig' => $faellig,
                'fristart' => $t->get('fristart') ?: null, 'personId' => $t->get('betreuterId'), 'person' => $t->get('betreuterName'),
                'zugewiesen' => $t->get('assignedUserName')];
        }

        usort($liste, fn ($a, $b) => [$a['faellig'], $a['name']] <=> [$b['faellig'], $b['name']]);

        return $liste;
    }

    /**
     * Aktive Akten im Umfang, die der Benutzer lesen darf.
     *
     * @param ?list<string> $benutzer
     * @return list<Entity>
     */
    private function personen(User $fuer, ?array $benutzer): array
    {
        $where = ['status' => 'Aktiv'] + ($benutzer !== null ? ['assignedUserId' => $benutzer] : []);

        return array_values(array_filter(iterator_to_array($this->entityManager->getRDBRepository('Betreuter')->where($where)->find()),
            fn ($p) => $this->aclManager->checkEntityRead($fuer, $p)));
    }

    /**
     * Je Person die nächste offene Berichtsfrist; Personen ohne jede offene Berichtsfrist mit Status „keine“.
     *
     * @param list<Entity> $personen
     * @return list<array<string, ?string>>
     */
    private function berichte(User $fuer, array $personen, string $heute, string $bis): array
    {
        if (!$personen) {
            return [];
        }

        $naechste = [];

        foreach ($this->aufgaben($fuer, null, ['fristart' => self::BERICHTE, 'betreuterId' => array_map(fn ($p) => $p->getId(), $personen)]) as $z) {
            $naechste[$z['personId']] ??= $z;
        }

        $liste = array_map(function (Entity $p) use ($naechste, $heute, $bis) {
            $z = $naechste[$p->getId()] ?? null;
            $status = !$z ? 'keine' : ($z['faellig'] < $heute ? 'ueberfaellig' : ($z['faellig'] <= $bis ? 'bald' : 'geplant'));

            return ['personId' => $p->getId(), 'person' => (string) $p->get('name'), 'aufgabeId' => $z['id'] ?? null,
                'aufgabe' => $z['name'] ?? null, 'fristart' => $z['fristart'] ?? null, 'frist' => $z['faellig'] ?? null, 'status' => $status];
        }, $personen);

        usort($liste, fn ($a, $b) => [self::REIHENFOLGE[$a['status']], $a['frist'] ?? '', $a['person']]
            <=> [self::REIHENFOLGE[$b['status']], $b['frist'] ?? '', $b['person']]);

        return $liste;
    }

    /**
     * Personen ohne persönlichen Kontakt seit der Warnfrist: noch nie zuerst, dann am längsten her.
     *
     * @param list<Entity> $personen
     * @return list<array{personId: string, person: string, letzterKontakt: ?string, tage: ?int}>
     */
    private function ohneKontakt(array $personen, string $heute, int $monate): array
    {
        $grenze = (new DateTimeImmutable($heute))->modify("-$monate months")->format('Y-m-d');
        $liste = [];

        foreach ($personen as $p) {
            $letzter = $p->get('letzterKontakt');

            if ($letzter === null || $letzter < $grenze) {
                $liste[] = ['personId' => $p->getId(), 'person' => (string) $p->get('name'), 'letzterKontakt' => $letzter,
                    'tage' => $letzter ? (int) (new DateTimeImmutable($letzter))->diff(new DateTimeImmutable($heute))->days : null];
            }
        }

        usort($liste, fn ($a, $b) => [$a['tage'] !== null, -($a['tage'] ?? 0), $a['person']] <=> [$b['tage'] !== null, -($b['tage'] ?? 0), $b['person']]);

        return $liste;
    }
}
