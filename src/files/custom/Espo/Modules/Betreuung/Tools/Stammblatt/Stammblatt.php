<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Stammblatt;

use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Stammblatt-Merkmale (ADR 0010): je Bereich (B2–B5, B10, B11) die Katalogzeilen aus metadata/app/betreuungStammblatt
 * mit den erfassten Einträgen der Person (Ist-Stand, Ressourcen, Wunsch, Ziel, Quelle, Status); unerfasste
 * Katalogzeilen bleiben leer, eigene Merkmale kommen dazu. Zeilen mit Rollen (Katalog: rollen) zeigen die Beteiligten
 * der Person in diesen Rollen („Rolle (Zusatz): Name“). Platzhalter je Bereich als Tabellenliste und Kurzfassung.
 */
class Stammblatt
{
    private const STATUS = ['bestätigt' => '✓', 'offen' => '?', 'nicht erforderlich' => '–'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Beteiligte $beteiligte,
    ) {}

    /**
     * @return list<array{name: string, label: string, merkmale: list<string>, rollen?: array<string, list<string>>}>
     */
    public function bereiche(): array
    {
        return array_values((array) $this->metadata->get(['app', 'betreuungStammblatt', 'bereiche']));
    }

    /**
     * Katalogzeilen des Bereichs mit den Einträgen der Person, danach eigene Merkmale.
     *
     * @return list<array{id: ?string, merkmal: string, istStand: string, ressourcen: string, wunsch: string, ziel: string,
     *     quelle: list<string>, status: string}>
     */
    public function zeilen(string $personId, string $bereich): array
    {
        $katalog = [];
        $rollenJeMerkmal = [];

        foreach ($this->bereiche() as $b) {
            if ($b['name'] === $bereich) {
                $katalog = $b['merkmale'];
                $rollenJeMerkmal = (array) ($b['rollen'] ?? []);
            }
        }

        $rollen = $this->beteiligte->rollen();
        $alle = $rollenJeMerkmal ? $this->beteiligte->liste($personId) : [];

        $eintraege = [];

        foreach ($this->entityManager->getRDBRepository('BetreuungMerkmal')
            ->where(['betreuterId' => $personId, 'bereich' => $bereich])->order('createdAt')->find() as $m) {
            $eintraege[(string) $m->get('merkmal')] ??= $m;
        }

        $zeile = fn (string $merkmal, ?Entity $m) => [
            'id' => $m?->getId(),
            'merkmal' => $merkmal,
            'istStand' => (string) $m?->get('istStand'),
            'ressourcen' => (string) $m?->get('ressourcen'),
            'wunsch' => (string) $m?->get('wunsch'),
            'ziel' => (string) $m?->get('ziel'),
            'quelle' => array_values((array) $m?->get('quelle')),
            'status' => (string) $m?->get('status'),
            'rollen' => $labels = array_values(array_filter(array_map(fn ($r) => $rollen[$r] ?? null, $rollenJeMerkmal[$merkmal] ?? []))),
            'beteiligte' => array_values(array_map(fn ($z) => ['typ' => $z['typ'], 'id' => $z['id'], 'name' => $z['name'],
                'anzeige' => Beteiligte::anzeige($z)], array_filter($alle, fn ($z) => in_array($z['rolle'], $labels, true)))),
        ];
        $zeilen = array_map(fn ($k) => $zeile($k, $eintraege[$k] ?? null), $katalog);

        foreach ($eintraege as $merkmal => $m) {
            in_array($merkmal, $katalog, true) || $zeilen[] = $zeile((string) $merkmal, $m);
        }

        return $zeilen;
    }

    /**
     * Platzhalter: merkmale.<bereich> (Tabellenzeilen) und merkmale.<bereich>.text (erfasste Zeilen als Stichpunkte).
     *
     * @return array<string, string|list<array<string, string>>>
     */
    public function platzhalter(Entity $p): array
    {
        $werte = [];

        foreach ($this->bereiche() as $b) {
            $zeilen = $this->zeilen($p->getId(), $b['name']);
            $werte['merkmale.' . $b['name']] = array_map(fn ($z) => [
                'merkmal' => $z['merkmal'],
                'istStand' => $z['istStand'],
                'ressourcen' => $z['ressourcen'],
                'wunsch' => $z['wunsch'],
                'ziel' => $z['ziel'],
                'quelle' => implode(', ', $z['quelle']),
                'status' => $z['status'],
                'quelleStatus' => implode(' · ', array_filter([implode(', ', $z['quelle']), self::STATUS[$z['status']] ?? ''])),
                'beteiligte' => implode("\n", array_column($z['beteiligte'], 'anzeige')),
            ], $zeilen);
            $werte['merkmale.' . $b['name'] . '.text'] = implode("\n", array_filter(array_map(fn ($z) => $this->kurz($z), $zeilen)));
        }

        return $werte;
    }

    /** Vor dem Speichern: Name = Merkmal, Zuständigkeit von der Person. */
    public function vorbereiten(Entity $m): void
    {
        $m->set('name', $m->get('merkmal'));
        $person = $m->isNew() && $m->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $m->get('betreuterId')) : null;

        if ($person) {
            $m->get('assignedUserId') || $m->set('assignedUserId', $person->get('assignedUserId'));
            $m->getLinkMultipleIdList('teams') || $m->set('teamsIds', $person->getLinkMultipleIdList('teams'));
        }
    }

    /**
     * @param array<string, mixed> $z
     */
    private function kurz(array $z): string
    {
        $zusatz = array_filter(['Wunsch' => $z['wunsch'], 'Ziel' => $z['ziel']]);

        if ($z['istStand'] === '' && !$zusatz) {
            return '';
        }

        $zusatzText = implode('; ', array_map(fn ($k, $v) => "$k: $v", array_keys($zusatz), $zusatz));

        return $z['merkmal'] . ': ' . trim($z['istStand'] . ($zusatzText !== '' ? ' (' . $zusatzText . ')' : ''));
    }
}
