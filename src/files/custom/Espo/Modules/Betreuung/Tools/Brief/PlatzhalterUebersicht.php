<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Brief;

use Espo\Entities\User;
use stdClass;

/**
 * Platzhalter-Übersicht (Plan 2c.3): alle Platzhalter, die eine Vorlage für eine Person nutzen kann, nach Gruppen
 * (Teil vor dem ersten Punkt) mit Beispielwert; Listen (Tabellenzeilen) mit ihren Feldern, Beispiel aus dem ersten Eintrag.
 */
class PlatzhalterUebersicht
{
    public function __construct(
        private BriefService $briefService,
        private User $user,
    ) {}

    /**
     * Für eine Person; Absender standardmäßig der Benutzer, Empfänger die Person (wie im Briefdialog änderbar).
     *
     * @return list<array{gruppe: string, eintraege: list<array{platzhalter: string, wert: string}>, listen: list<array<string, mixed>>}>
     */
    public function fuerPerson(stdClass $d): array
    {
        $person = (string) ($d->betreuterId ?? '');

        return $this->liste($this->briefService->platzhalter((object) [
            'betreuterId' => $person,
            'absender' => ($d->absender ?? '') ?: 'User:' . $this->user->getId(),
            'empfaenger' => ($d->empfaenger ?? '') ?: 'Betreuter:' . $person,
            'vorgangId' => $d->vorgangId ?? null,
            'stichtag' => $d->stichtag ?? null,
            'profilId' => $d->profilId ?? null,
        ]));
    }

    /**
     * @param array<string, mixed> $werte
     * @return list<array{gruppe: string, eintraege: list<array{platzhalter: string, wert: string}>, listen: list<array<string, mixed>>}>
     */
    public function liste(array $werte): array
    {
        $gruppen = [];
        ksort($werte);

        foreach ($werte as $name => $wert) {
            // Gruppe: Teil vor dem ersten Punkt; Listen ohne Punkt bilden ihre eigene Gruppe, sonstige ohne Punkt „allgemein“
            $gruppe = str_contains($name, '.') ? strstr($name, '.', true) : (is_array($wert) ? $name : 'allgemein');
            $gruppen[$gruppe] ??= ['gruppe' => $gruppe, 'eintraege' => [], 'listen' => []];

            if (is_array($wert)) {
                $erster = (array) ($wert[0] ?? []);
                $gruppen[$gruppe]['listen'][] = ['name' => $name, 'anzahl' => count($wert), 'felder' => array_map(
                    fn ($f) => ['platzhalter' => '{{' . $name . '.' . $f . '}}', 'wert' => (string) $erster[$f]], array_keys($erster))];
            } else {
                $gruppen[$gruppe]['eintraege'][] = ['platzhalter' => '{{' . $name . '}}', 'wert' => (string) $wert];
            }
        }

        // „allgemein“ zuerst, sonst alphabetisch
        uksort($gruppen, fn ($a, $b) => [$a !== 'allgemein', $a] <=> [$b !== 'allgemein', $b]);

        return array_values($gruppen);
    }
}
