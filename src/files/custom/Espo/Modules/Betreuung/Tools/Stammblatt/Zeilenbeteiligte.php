<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Stammblatt;

use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Beteiligte in den Rollen einer Stammblatt-Zeile auch am Merkmal eintragen (Felder Institutionen/Kontaktpersonen), damit
 * Formular und Zeile dasselbe zeigen. Nur ergänzend: am Merkmal entfernte Einträge kommen erst mit einer neuen Rolle wieder.
 */
class Zeilenbeteiligte
{
    private const LINKS = ['Account' => 'institutionen', 'Contact' => 'kontakte'];

    public function __construct(
        private EntityManager $entityManager,
        private Stammblatt $stammblatt,
        private Beteiligte $beteiligte,
    ) {}

    /** Für alle aktuellen Merkmale der Person die Beteiligten der Zeilen-Rollen verknüpfen. */
    public function abgleichen(Entity $person): void
    {
        $aktiv = array_filter($this->beteiligte->liste($person->getId()), fn ($z) => $z['aktiv'] && $z['rolle'] !== '');

        if (!$aktiv) {
            return;
        }

        $repo = $this->entityManager->getRDBRepository('BetreuungMerkmal');

        foreach ($repo->where(['betreuterId' => $person->getId(), 'OR' => [['gueltigBis' => null], ['gueltigBis>=' => date('Y-m-d')]]])->find() as $m) {
            $rollen = $this->stammblatt->rollenDerZeile((string) $m->get('bereich'), (string) $m->get('merkmal'));

            foreach ($aktiv as $z) {
                if (!in_array($z['rolle'], $rollen, true)) {
                    continue;
                }

                $beziehung = $repo->getRelation($m, self::LINKS[$z['typ']]);
                $ziel = $this->entityManager->getEntityById($z['typ'], $z['id']);
                $ziel && !$beziehung->isRelated($ziel) && $beziehung->relate($ziel);
            }
        }
    }

    /**
     * Rolle in der Akte setzen und die Merkmale nachziehen.
     *
     * @param array<string, mixed> $werte
     */
    public function setzenUndAbgleichen(Entity $person, string $typ, string $id, array $werte): void
    {
        $this->beteiligte->setzen($person, $typ, $id, $werte);
        $this->abgleichen($person);
    }

    /** Neuer Stand ohne eigene Auswahl: Institutionen und Kontakte des vorherigen Stands übernehmen. */
    public function vonVorgaenger(Entity $m): void
    {
        $vorher = $m->get('vorgaengerId') ? $this->entityManager->getEntityById('BetreuungMerkmal', $m->get('vorgaengerId')) : null;
        $repo = $this->entityManager->getRDBRepository('BetreuungMerkmal');

        foreach ($vorher ? self::LINKS : [] as $link) {
            $neu = $repo->getRelation($m, $link);

            if ($neu->count()) {
                continue;
            }

            foreach ($repo->getRelation($vorher, $link)->find() as $e) {
                $neu->relate($e);
            }
        }
    }
}
