<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Beteiligte;

use Espo\Core\Exceptions\Forbidden;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Löschsperre (Plan 2c.6): Institutionen und Kontakte mit einer Rolle in einer Akte (auch beendet – sie gehört zum
 * Verlauf) oder als Betreuungsgericht eingetragen lassen sich nicht löschen; die Meldung nennt die Akten. Sonst blieben
 * verwaiste Verknüpfungen zurück. Doppelte Einträge führt man mit „Zusammenführen“ zusammen.
 */
class Loeschsperre
{
    private const LINK = ['Account' => 'institutionen', 'Contact' => 'kontakte'];
    /** > 0, solange EspoCRM zusammenführt: die Rollen sind dann schon beim Ziel, der doppelte Eintrag darf weg */
    private static int $freigabe = 0;

    public function __construct(private EntityManager $entityManager) {}

    /**
     * Beim Zusammenführen: Sperre für die Dauer von $f aufheben.
     *
     * @template T
     * @param callable(): T $f
     * @return T
     */
    public static function waehrendZusammenfuehren(callable $f): mixed
    {
        self::$freigabe++;

        try {
            return $f();
        } finally {
            self::$freigabe--;
        }
    }

    /** @throws Forbidden */
    public function pruefen(Entity $e): void
    {
        if (self::$freigabe > 0) {
            return;
        }

        $treffer = [];
        $link = self::LINK[$e->getEntityType()] ?? null;

        if (!$link) {
            return;
        }

        foreach ($this->entityManager->getRDBRepository($e->getEntityType())->getRelation($e, 'betreute')->find() as $p) {
            $rolle = $this->entityManager->getRDBRepository('Betreuter')->getRelation($p, $link)->getColumn($e, 'rolle');
            $treffer[] = $p->get('name') . ($rolle ? " ($rolle)" : '');
        }

        if ($e->getEntityType() === 'Account') {
            foreach ($this->entityManager->getRDBRepository('Betreuter')->where(['betreuungsgerichtId' => $e->getId()])
                ->select(['id', 'name'])->find() as $p) {
                $treffer[] = $p->get('name') . ' (Betreuungsgericht)';
            }
        }

        if ($treffer) {
            $treffer = array_values(array_unique($treffer));
            $mehr = count($treffer) > 5 ? ' und ' . (count($treffer) - 5) . ' weitere' : '';

            throw new Forbidden('„' . $e->get('name') . '“ kann nicht gelöscht werden: Rolle in der Akte von '
                . implode(', ', array_slice($treffer, 0, 5)) . $mehr
                . '. Zuerst die Rolle dort entfernen (Allgemein → Zeilenmenü), doppelte Einträge zusammenführen.');
        }
    }
}
