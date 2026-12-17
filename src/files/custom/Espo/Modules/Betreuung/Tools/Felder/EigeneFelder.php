<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Felder;

use Espo\Core\DataManager;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Conflict;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Utils\Metadata;
use Espo\Entities\User;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\Tools\FieldManager\FieldManager;

/**
 * Eigene Stammdatenfelder der betreuten Person (Wunsch des Nutzers, 15.12.2026): ein Datensatz „Eigenes Feld“ legt über
 * den Feld-Manager von EspoCRM ein Feld an der Person an (custom/, übersteht Updates der Erweiterung) und stellt es in
 * eine Zeile der Themenkarten (Stammblatt::bereiche). Von dort erscheint es in Karte, Gespräch, Aktenauszug, Vorgang,
 * Stammblatt und als Platzhalter. Anlegen und Ändern nur für Administratoren; die Art ist nach dem Anlegen fest;
 * ausblenden behält die Einträge, löschen geht nur ohne Einträge. Aus einem Feld lässt sich ein Standardvorgang bilden.
 */
class EigeneFelder
{
    /** Art → Feldtyp von EspoCRM */
    public const TYPEN = ['Text' => 'varchar', 'Langer Text' => 'text', 'Auswahl' => 'enum', 'Mehrfachauswahl' => 'multiEnum',
        'Datum' => 'date', 'Ja/Nein' => 'bool', 'Zahl' => 'float'];

    /** Vorgangsart des Standardvorgangs je Themenkarte */
    private const VORGANGSART = ['biografie' => 'Sonstiges', 'sozial' => 'Sonstiges', 'gesundheit' => 'Gesundheitssorge', 'wohnen' => 'Wohnen',
        'behoerden' => 'Behörden und Sozialleistungen', 'vorsorge' => 'Sonstiges'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private DataManager $dataManager,
        private FieldManager $fieldManager,
        private User $user,
    ) {}

    /**
     * Vor dem Speichern: Rechte, Art fest, Werte prüfen; neu → Feld an der Person anlegen, sonst Bezeichnung und Werte
     * nachziehen.
     */
    public function speichern(Entity $e): void
    {
        $this->nurAdmin();
        $typ = (string) $e->get('typ');

        if (!isset(self::TYPEN[$typ])) {
            throw new BadRequest('Unbekannte Art des Feldes.');
        }

        if (!$e->isNew() && $e->isAttributeChanged('typ')) {
            throw new BadRequest('Die Art eines Feldes lässt sich nach dem Anlegen nicht ändern – bitte ein neues Feld anlegen.');
        }

        // nur Aktiv, Themenkarte oder Zeile geändert: am Feld der Person nichts zu tun
        if (!$e->isNew() && !$e->isAttributeChanged('name') && !$e->isAttributeChanged('optionen')) {
            return;
        }

        $werte = self::werte((string) $e->get('optionen'));

        if (in_array($typ, ['Auswahl', 'Mehrfachauswahl'], true) && !$werte) {
            throw new BadRequest('Für eine Auswahl bitte mindestens einen Wert eintragen (ein Wert je Zeile).');
        }

        $defs = ['label' => trim((string) $e->get('name')), 'audited' => true]
            + ($typ === 'Auswahl' ? ['options' => ['', ...$werte]] : []) + ($typ === 'Mehrfachauswahl' ? ['options' => $werte] : []);

        if ($e->isNew()) {
            $name = $this->fieldManager->create('Betreuter', $this->freierName((string) $e->get('name')),
                ['type' => self::TYPEN[$typ]] + $defs + ($typ === 'Ja/Nein' ? ['default' => false] : []));
            $e->set('feld', $name);
        } else {
            $this->fieldManager->update('Betreuter', (string) $e->get('feld'), $defs);
        }

        $this->dataManager->rebuild(['Betreuter']);
    }

    /**
     * Vor dem Löschen: nur Administratoren und nur ohne Einträge; danach das Feld an der Person entfernen.
     *
     * @throws Conflict
     */
    public function loeschenPruefen(Entity $e): void
    {
        $this->nurAdmin();
        $n = $this->mitEintrag((string) $e->get('feld'));

        if ($n) {
            throw new Conflict("$n " . ($n === 1 ? 'Person hat' : 'Personen haben') . ' einen Eintrag in „' . $e->get('name')
                . '“. Statt zu löschen bitte „Aktiv“ abschalten – dann bleiben die Einträge erhalten.');
        }
    }

    public function entfernen(Entity $e): void
    {
        $feld = (string) $e->get('feld');

        if ($feld !== '' && $this->metadata->get(['entityDefs', 'Betreuter', 'fields', $feld, 'isCustom'])) {
            $this->fieldManager->delete('Betreuter', $feld);
            $this->dataManager->rebuild(['Betreuter']);
        }
    }

    /**
     * Standardvorgang aus einem Feld: das Feld als Hinweis, seine Zeile der Themenkarte, Feld in der Beschreibung.
     */
    public function standardvorgang(Entity $f): Entity
    {
        $this->nurAdmin();
        $feld = (string) $f->get('feld');
        $typ = (string) $f->get('typ');

        return $this->entityManager->createEntity('BetreuungStandardvorgang', [
            'name' => (string) $f->get('name'),
            'vorgangsart' => self::VORGANGSART[(string) $f->get('bereich')] ?? 'Sonstiges',
            'stammblattZeilen' => $f->get('bereich') . ' | ' . $f->get('merkmal'),
            // Ja/Nein: nur wenn „ja“; sonst sobald etwas eingetragen ist
            'signale' => 'feld:' . $feld . ($typ === 'Ja/Nein' ? '=ja' : ''),
            'beschreibung' => $f->get('name') . ': {{betreuter.' . $feld . '}}',
            'aktiv' => true,
        ]);
    }

    /**
     * @return list<string> Werte aus dem Textfeld, ein Wert je Zeile, ohne Leerzeilen und Doppelte
     */
    public static function werte(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), 'strlen')));
    }

    /** „Haustier & Versorgung“ → haustierVersorgung (Feld-Manager setzt „c“ davor) */
    public static function basisname(string $bezeichnung): string
    {
        $t = strtr(mb_strtolower(trim($bezeichnung)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $woerter = array_values(array_filter(preg_split('/[^a-z0-9]+/', $t) ?: [], 'strlen'));
        $name = implode('', array_map(fn ($w, $i) => $i ? ucfirst($w) : $w, $woerter, array_keys($woerter)));
        $name = preg_match('/^[a-z]/', $name) ? $name : 'feld' . ucfirst($name);

        return substr($name, 0, 40);
    }

    private function freierName(string $bezeichnung): string
    {
        $basis = self::basisname($bezeichnung);
        $name = $basis;

        for ($i = 2; $this->metadata->get(['entityDefs', 'Betreuter', 'fields', 'c' . ucfirst($name)])
            || $this->metadata->get(['entityDefs', 'Betreuter', 'fields', $name]); $i++) {
            $name = $basis . $i;
        }

        return $name;
    }

    private function mitEintrag(string $feld): int
    {
        $typ = $this->metadata->get(['entityDefs', 'Betreuter', 'fields', $feld, 'type']);

        if (!$typ) {
            return 0;
        }

        $wo = match ($typ) {
            'bool' => [$feld => true],
            'multiEnum' => ['AND' => [[$feld . '!=' => null], [$feld . '!=' => '[]']]],
            'float', 'date' => [$feld . '!=' => null],
            default => ['AND' => [[$feld . '!=' => null], [$feld . '!=' => '']]],
        };

        return $this->entityManager->getRDBRepository('Betreuter')->where($wo)->count();
    }

    /** @throws Forbidden */
    private function nurAdmin(): void
    {
        if (!$this->user->isAdmin() && !$this->user->isSystem()) {
            throw new Forbidden('Eigene Felder legen nur Administratoren an.');
        }
    }
}
