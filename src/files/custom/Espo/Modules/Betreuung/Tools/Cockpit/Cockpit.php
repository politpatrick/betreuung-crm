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
 * 14 Tage, je aktiver Person die nächste Berichtsfrist mit Status (auch „keine“) und Personen ohne persönlichen Kontakt
 * seit der Warnfrist. Umfang „mein“ (mir zugewiesen), „team“ (meinen Teams) oder „alle“; immer nur, was der Benutzer
 * lesen darf.
 */
class Cockpit
{
    public const BERICHTE = ['Vermögensverzeichnis', 'Anfangsbericht', 'Jahresbericht', 'Rechnungslegung'];
    private const TAGE = 14;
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
     * @return array<string, mixed>
     */
    public function daten(User $fuer, string $umfang, string $heute): array
    {
        $benutzer = $this->benutzer($fuer, $umfang);
        $bis = (new DateTimeImmutable($heute))->modify('+' . self::TAGE . ' days')->format('Y-m-d');
        $ueberfaellig = [];
        $bald = [];

        foreach ($this->aufgaben($fuer, $benutzer, ['OR' => [['dateEndDate<=' => $bis], ['dateEnd<=' => $bis . ' 23:59:59']]]) as $z) {
            $z['faellig'] < $heute ? $ueberfaellig[] = $z : ($z['faellig'] <= $bis && $bald[] = $z);
        }

        $monate = (int) ($this->config->get('betreuungKontaktWarnungMonate') ?: LetzterKontakt::WARNUNG_MONATE);
        $personen = $this->personen($fuer, $benutzer);

        return [
            'umfang' => $umfang,
            'heute' => $heute,
            'ueberfaellig' => $ueberfaellig,
            'bald' => $bald,
            'berichte' => $this->berichte($fuer, $personen, $heute, $bis),
            'ohneKontakt' => $this->ohneKontakt($personen, $heute, $monate),
            'kontaktMonate' => $monate,
        ];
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
