<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Protokoll;

use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Änderungsprotokoll (Plan 14c): Einträge im Verlauf der Person für das, was das Feldprotokoll von EspoCRM nicht
 * erfasst – Einträge der Akte angelegt oder gelöscht, Rollen in der Akte geändert, Kontoauszug eingelesen.
 * Feldänderungen selbst stehen im Audit-Protokoll („audited“ in den entityDefs).
 */
class Verlauf
{
    /** Objekte, deren Anlegen und Löschen im Verlauf der Person erscheint */
    public const OBJEKTE = ['BetreuungAngabe', 'BetreuungVermoegen', 'BetreuungVermoegensstand', 'BetreuungGenehmigung',
        'BetreuungZahlung', 'BetreuungMerkmal', 'BetreuungBuchung'];
    private const ANGABEN = ['diagnose' => 'Diagnose', 'medikament' => 'Medikament', 'allergie' => 'Allergie/Unverträglichkeit',
        'hilfsmittel' => 'Hilfsmittel'];

    public function __construct(private EntityManager $entityManager) {}

    public function eintrag(?string $personId, string $text): void
    {
        $personId && $this->entityManager->createEntity('Note', ['type' => 'Post', 'parentType' => 'Betreuter', 'parentId' => $personId,
            'post' => $text]);
    }

    /** „angelegt“ bzw. „gelöscht“ für einen Eintrag der Akte (OBJEKTE). */
    public function objekt(Entity $e, bool $neu): void
    {
        $posten = $e->get('postenId') ? $this->entityManager->getEntityById('BetreuungVermoegen', $e->get('postenId')) : null;
        $was = $neu ? 'angelegt' : 'gelöscht';
        $text = match ($e->getEntityType()) {
            'BetreuungAngabe' => (self::ANGABEN[$e->get('art')] ?? 'Angabe') . " $was: "
                . trim($e->get('code') . ' ' . $e->get('name')),
            'BetreuungVermoegen' => "Vermögensposten $was: " . $e->get('name') . (($i = $this->name('Account', $e->get('institutId'))) ? " ($i)" : ''),
            'BetreuungVermoegensstand' => "Vermögensstand $was: " . $posten?->get('name') . ' zum ' . self::datum($e->get('stichtag'))
                . ': ' . self::euro($e->get('betrag')),
            'BetreuungGenehmigung' => "Genehmigung $was: " . ($e->get('art') ?: $e->get('name')),
            'BetreuungZahlung' => "Zahlung $was: " . $e->get('name') . ' (' . $e->get('richtung') . ', ' . self::euro($e->get('betrag'))
                . ' ' . $e->get('turnus') . ')',
            'BetreuungMerkmal' => 'Stammblatt-Zeile ' . ($neu && $e->get('vorgaengerId') ? 'fortgeschrieben' : $was) . ': ' . $e->get('merkmal'),
            'BetreuungBuchung' => "Kontobewegung $was: " . trim($posten?->get('name') . ' ' . self::datum($e->get('datum')) . ' '
                . self::euro($e->get('betrag')) . ' ' . $e->get('gegenseite')),
        };

        $this->eintrag($e->get('betreuterId') ?: $posten?->get('betreuterId'), $text);
    }

    private function name(string $typ, ?string $id): ?string
    {
        return $id ? $this->entityManager->getEntityById($typ, $id)?->get('name') : null;
    }

    public static function datum(?string $d): string
    {
        return $d ? date('d.m.Y', strtotime($d)) : '–';
    }

    public static function euro(mixed $betrag): string
    {
        $b = (float) $betrag;

        return ($b < 0 ? '−' : '') . number_format(abs($b), 2, ',', '.') . ' €';
    }
}
