<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Gespraeche;

use Espo\Core\Utils\Metadata;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Jahresbericht-Gespräch (Plan 26b): Die Antworten stehen am Kontaktnachweis (Feld „gespraech“: antworten je Abschnitt
 * und Perspektive, empfehlung = Nummer der Einschätzung). Hier: das letzte Gespräch einer Person (im Zeitraum) und die
 * Platzhalter für den Bericht – {{gespraech.1.1}} (alle Perspektiven mit Überschrift), {{gespraech.1.1.sicht}} usw.,
 * {{gespraech.kasten.0}}–4 (■ für die gewählte Einschätzung, sonst □), {{gespraech.datum}}.
 */
class Berichtsgespraech
{
    public const LEITFADEN = 'Jahresbericht-Gespräch';

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
    ) {}

    /** @return array<string, mixed> Leitfaden aus metadata app/betreuungGespraeche (perspektiven, jahresbericht) */
    public function katalog(): array
    {
        return (array) $this->metadata->get(['app', 'betreuungGespraeche']);
    }

    /** Neuestes stattgefundenes Jahresbericht-Gespräch, auf Wunsch nur im Zeitraum. */
    public function letztes(string $personId, ?string $von = null, ?string $bis = null): ?Entity
    {
        $wo = ['parentType' => 'Betreuter', 'parentId' => $personId, 'leitfaden' => self::LEITFADEN, 'status' => 'Held'];
        $von && $wo['dateStart>='] = $von . ' 00:00:00';
        $bis && $wo['dateStart<='] = $bis . ' 23:59:59';

        return $this->entityManager->getRDBRepository('Meeting')->where($wo)->order('dateStart', 'DESC')->findOne();
    }

    /** @return array{antworten: array<string, array<string, string>>, empfehlung: ?int} */
    public static function daten(?Entity $m): array
    {
        $g = $m ? json_decode((string) json_encode($m->get('gespraech') ?? []), true) : [];

        return ['antworten' => (array) ($g['antworten'] ?? []), 'empfehlung' => isset($g['empfehlung']) ? (int) $g['empfehlung'] : null];
    }

    /** @return array<string, string> */
    public function platzhalter(Entity $p, ?string $von, string $bis): array
    {
        $k = $this->katalog();
        $m = $this->letztes($p->getId(), $von, $bis);
        $d = self::daten($m);
        $werte = ['gespraech.datum' => $m && $m->get('dateStart') ? date('d.m.Y', (int) strtotime((string) $m->get('dateStart'))) : ''];

        foreach ($k['jahresbericht']['schritte'] ?? [] as $s) {
            foreach ($s['abschnitte'] as $a) {
                $teile = [];

                foreach ($k['perspektiven'] ?? [] as $persp => $label) {
                    $text = trim((string) ($d['antworten'][$a['nr']][$persp] ?? ''));
                    $werte["gespraech.{$a['nr']}.$persp"] = $text;
                    $text !== '' && $teile[] = "$label: $text";
                }

                $werte["gespraech.{$a['nr']}"] = implode("\n", $teile);
            }
        }

        foreach (array_keys($k['jahresbericht']['empfehlung'] ?? []) as $i) {
            $werte["gespraech.kasten.$i"] = $d['empfehlung'] === $i ? '■' : '□';
        }

        return $werte;
    }
}
