<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\Utils\Config;
use Espo\Core\Utils\Config\ConfigWriter;
use Espo\ORM\EntityManager;

/**
 * Fristen-Cockpit (Plan 5) im Dashboard, je einmal (Merker, damit eigene Änderungen danach bleiben):
 * 1. betreuungCockpitDashlet – oben einsetzen, in den Standard und in Dashboards mit den Kacheln der Erweiterung;
 * 2. betreuungCockpitAllein – Wunsch des Nutzers (11.12.2026): nur noch das Cockpit, seitenfüllend; die vier
 *    Standardkacheln (Aufgaben, Vorgänge, Kalender, E-Mails) fallen weg, selbst hinzugefügte rücken darunter;
 * 3. betreuungCockpitPanels – Wunsch des Nutzers (11.12.2026): statt des einen Cockpits sechs flache Panels, je zwei
 *    nebeneinander in drei Reihen (Höhe 1), damit die Startseite ohne Scrollen passt.
 */
class Cockpit implements Schritt
{
    public const ID = 'bt-cockpit';
    /** Dashlet-Höhe: EspoCRM rechnet eine Einheit als vier Rasterzeilen (je ca. 46 px); 3,75 ≈ 690 px passt mit
     *  Kopfzeile auf eine Laptop-Bildschirmseite */
    public const HOEHE = 3.75;
    private const STANDARD = ['bt-aufgaben', 'bt-vorgaenge', 'bt-kalender', 'bt-emails'];
    /** Panels: Dashlet-Name => [Kachel-ID, Titel], in Lesereihenfolge */
    public const PANELS = ['BetreuungUeberfaellig', 'BetreuungBald', 'BetreuungTermine', 'BetreuungBerichte', 'BetreuungOhneKontakt',
        'BetreuungEmails'];
    private const PANEL_DATEN = [
        'BetreuungUeberfaellig' => ['bt-ueberfaellig', 'Überfällig'],
        'BetreuungBald' => ['bt-bald', 'Nächste 14 Tage'],
        'BetreuungTermine' => ['bt-termine', 'Termine (7 Tage)'],
        'BetreuungBerichte' => ['bt-berichte', 'Berichte'],
        'BetreuungOhneKontakt' => ['bt-ohne-kontakt', 'Ohne Kontakt'],
        'BetreuungEmails' => ['bt-mails-ungelesen', 'E-Mails ungelesen'],
    ];

    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
        private ConfigWriter $configWriter,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $schritte = ['betreuungCockpitDashlet' => [self::class, 'einfuegen'], 'betreuungCockpitAllein' => [self::class, 'allein'],
            'betreuungCockpitPanels' => [self::class, 'panels']];

        foreach ($schritte as $merker => $schritt) {
            if ($this->config->get($merker)) {
                continue;
            }

            $this->anwenden($schritt);
            $this->configWriter->set($merker, true);
            $this->configWriter->save();
        }
    }

    /** Schritt auf den Standard und auf die Dashboards aller aktiven Benutzer anwenden. */
    private function anwenden(callable $schritt): void
    {
        if ($neu = $schritt($this->config->get('dashboardLayout') ?? [], $this->config->get('dashletsOptions') ?? (object) [])) {
            $this->configWriter->set('dashboardLayout', $neu[0]);
            $this->configWriter->set('dashletsOptions', $neu[1]);
        }

        foreach ($this->entityManager->getRDBRepository('User')->where(['type' => ['admin', 'regular'], 'isActive' => true])->find() as $u) {
            $p = $this->entityManager->getEntityById('Preferences', $u->getId());

            if ($p && ($neu = $schritt($p->get('dashboardLayout') ?? [], $p->get('dashletsOptions') ?? (object) []))) {
                $p->set(['dashboardLayout' => $neu[0], 'dashletsOptions' => $neu[1]]);
                $this->entityManager->saveEntity($p);
            }
        }
    }

    /**
     * Cockpit oben in den ersten Reiter eines Dashboards der Erweiterung; null, wenn nichts zu tun ist.
     *
     * @param list<object> $layout
     * @return ?array{list<object>, object}
     */
    public static function einfuegen(array $layout, object $optionen): ?array
    {
        $layout = json_decode(json_encode($layout));
        $optionen = json_decode(json_encode($optionen)) ?: (object) [];
        $ids = array_merge(...array_map(fn ($t) => array_column((array) ($t->layout ?? []), 'id'), $layout ?: [(object) []]));

        if (!$layout || !in_array('bt-aufgaben', $ids, true) || in_array(self::ID, $ids, true)) {
            return null;
        }

        foreach ($layout[0]->layout as $kachel) {
            $kachel->y = ($kachel->y ?? 0) + self::HOEHE;
        }

        array_unshift($layout[0]->layout, (object) ['id' => self::ID, 'name' => 'BetreuungCockpit', 'x' => 0, 'y' => 0, 'width' => 4,
            'height' => self::HOEHE]);
        $optionen->{self::ID} = (object) ['title' => 'Fristen-Cockpit', 'umfang' => 'mein'];

        return [$layout, $optionen];
    }

    /**
     * Nur noch das Cockpit: Standardkacheln der Erweiterung entfernen, Cockpit oben seitenfüllend, übrige darunter;
     * null, wenn kein Cockpit im ersten Reiter ist oder nichts zu tun bleibt.
     *
     * @param list<object> $layout
     * @return ?array{list<object>, object}
     */
    public static function allein(array $layout, object $optionen): ?array
    {
        $layout = json_decode(json_encode($layout));
        $optionen = json_decode(json_encode($optionen)) ?: (object) [];
        $kacheln = $layout[0]->layout ?? [];
        $ids = array_column($kacheln, 'id');

        if (!in_array(self::ID, $ids, true) || (!array_intersect(self::STANDARD, $ids) && (float) self::cockpit($kacheln)->height === self::HOEHE)) {
            return null;
        }

        $uebrig = array_values(array_filter($kacheln, fn ($k) => $k->id !== self::ID && !in_array($k->id, self::STANDARD, true)));
        $oben = min(array_merge([PHP_INT_MAX], array_map(fn ($k) => $k->y, $uebrig)));

        foreach ($uebrig as $k) {
            $k->y = $k->y - $oben + self::HOEHE;
        }

        $cockpit = self::cockpit($kacheln);
        $cockpit->x = 0;
        $cockpit->y = 0;
        $cockpit->width = 4;
        $cockpit->height = self::HOEHE;
        $layout[0]->layout = [$cockpit, ...$uebrig];

        foreach (self::STANDARD as $id) {
            unset($optionen->$id);
        }

        return [$layout, $optionen];
    }

    /** @param list<object> $kacheln */
    private static function cockpit(array $kacheln): object
    {
        return array_values(array_filter($kacheln, fn ($k) => $k->id === self::ID))[0];
    }

    /**
     * Sechs Panels statt des Cockpits: je zwei nebeneinander in drei Reihen (Höhe 1), übrige Kacheln darunter; der
     * Umfang des Cockpits geht auf alle Panels über. null, wenn kein Cockpit im ersten Reiter ist.
     *
     * @param list<object> $layout
     * @return ?array{list<object>, object}
     */
    public static function panels(array $layout, object $optionen): ?array
    {
        $layout = json_decode(json_encode($layout));
        $optionen = json_decode(json_encode($optionen)) ?: (object) [];
        $kacheln = $layout[0]->layout ?? [];

        if (!in_array(self::ID, array_column($kacheln, 'id'), true)) {
            return null;
        }

        $umfang = $optionen->{self::ID}->umfang ?? 'mein';
        $uebrig = array_values(array_filter($kacheln, fn ($k) => $k->id !== self::ID));
        $oben = min(array_merge([PHP_INT_MAX], array_map(fn ($k) => $k->y, $uebrig)));
        $neu = [];

        foreach (self::PANELS as $i => $name) {
            [$id, $titel] = self::PANEL_DATEN[$name];
            $neu[] = (object) ['id' => $id, 'name' => $name, 'x' => ($i % 2) * 2, 'y' => intdiv($i, 2), 'width' => 2, 'height' => 1];
            $optionen->$id = (object) ['title' => $titel, 'umfang' => $umfang];
        }

        foreach ($uebrig as $k) {
            $k->y = $k->y - $oben + 3;
        }

        $layout[0]->layout = [...$neu, ...$uebrig];
        unset($optionen->{self::ID});

        return [$layout, $optionen];
    }
}
