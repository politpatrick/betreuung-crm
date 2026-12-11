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
 *    Standardkacheln (Aufgaben, Vorgänge, Kalender, E-Mails) fallen weg, selbst hinzugefügte rücken darunter.
 */
class Cockpit implements Schritt
{
    public const ID = 'bt-cockpit';
    /** Dashlet-Höhe: EspoCRM rechnet eine Einheit als vier Rasterzeilen (je ca. 46 px); 3,75 ≈ 690 px passt mit
     *  Kopfzeile auf eine Laptop-Bildschirmseite */
    public const HOEHE = 3.75;
    private const STANDARD = ['bt-aufgaben', 'bt-vorgaenge', 'bt-kalender', 'bt-emails'];

    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
        private ConfigWriter $configWriter,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        foreach (['betreuungCockpitDashlet' => [self::class, 'einfuegen'], 'betreuungCockpitAllein' => [self::class, 'allein']] as $merker => $schritt) {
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
}
