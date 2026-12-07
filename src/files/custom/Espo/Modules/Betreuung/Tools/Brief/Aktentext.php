<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Brief;

use Espo\Entities\User;
use Espo\ORM\Entity;

/**
 * Texte mit Platzhaltern aus der Akte füllen (Beschreibungen von Aufgaben und Vorgängen) – dieselben Werte wie in
 * Briefvorlagen, Absender ist der angemeldete Benutzer.
 */
class Aktentext
{
    public function __construct(
        private BriefService $briefService,
        private User $user,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function werte(Entity $person): array
    {
        return $this->briefService->platzhalter((object) ['betreuterId' => $person->getId(),
            'absender' => 'User:' . $this->user->getId(), 'empfaenger' => 'Betreuter:' . $person->getId()]);
    }

    /**
     * Platzhalter ersetzen; leere Werte werden $leer (in Beschreibungen „–“: so sieht man, was in der Akte fehlt),
     * unbekannte und Listen werden leer.
     *
     * @param array<string, mixed> $werte
     */
    public function fuellen(string $text, array $werte, string $leer = '–'): string
    {
        return trim((string) preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}/u',
            fn ($m) => !array_key_exists($m[1], $werte) || is_array($werte[$m[1]]) ? ''
                : (trim((string) $werte[$m[1]]) === '' ? $leer : (string) $werte[$m[1]]), $text));
    }
}
