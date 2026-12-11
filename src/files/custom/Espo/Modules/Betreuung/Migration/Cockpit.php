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
 * Fristen-Cockpit (Plan 5) einmalig oben ins Dashboard: in den Standard für neue Benutzer und in die Dashboards der
 * Benutzer, die noch das Dashboard der Erweiterung haben (Kachel „bt-aufgaben“). Merker betreuungCockpitDashlet –
 * wer das Cockpit danach entfernt, bekommt es nicht wieder.
 */
class Cockpit implements Schritt
{
    public const ID = 'bt-cockpit';
    private const HOEHE = 5;

    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
        private ConfigWriter $configWriter,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        if ($this->config->get('betreuungCockpitDashlet')) {
            return;
        }

        if ($neu = self::einfuegen($this->config->get('dashboardLayout') ?? [], $this->config->get('dashletsOptions') ?? (object) [])) {
            $this->configWriter->set('dashboardLayout', $neu[0]);
            $this->configWriter->set('dashletsOptions', $neu[1]);
        }

        foreach ($this->entityManager->getRDBRepository('User')->where(['type' => ['admin', 'regular'], 'isActive' => true])->find() as $u) {
            $p = $this->entityManager->getEntityById('Preferences', $u->getId());

            if ($p && ($neu = self::einfuegen($p->get('dashboardLayout') ?? [], $p->get('dashletsOptions') ?? (object) []))) {
                $p->set(['dashboardLayout' => $neu[0], 'dashletsOptions' => $neu[1]]);
                $this->entityManager->saveEntity($p);
            }
        }

        $this->configWriter->set('betreuungCockpitDashlet', true);
        $this->configWriter->save();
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
}
