<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Kontakte;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Utils\Config;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Persönliche Kontakte (§ 1821 Abs. 5, § 1863 Abs. 3 Nr. 1 BGB) sind stattgefundene Kontaktnachweise „mit der Person“
 * (und alte Anrufe) an der betreuten Person oder an einem ihrer Vorgänge – jede Kontaktart außer der Aktennotiz zählt;
 * Kontakte für die Person mit Dritten nicht (Entscheidung 10.12.2026). Der jüngste steht als „Letzter persönlicher
 * Kontakt“ (Tag in der Zeitzone des Büros) an der Person.
 */
class LetzterKontakt
{
    public const TYPEN = ['Meeting' => 'meeting', 'Call' => 'call'];
    /** Standard für die Warnung, änderbar über Config „betreuungKontaktWarnungMonate“ */
    public const WARNUNG_MONATE = 3;

    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
    ) {}

    /**
     * Personen, die ein Termin bzw. Anruf berührt (vor und nach der Änderung).
     *
     * @return string[]
     */
    public function personenVon(Entity $aktivitaet): array
    {
        $ids = [];

        foreach ([[$aktivitaet->get('parentType'), $aktivitaet->get('parentId')],
                  [$aktivitaet->getFetched('parentType'), $aktivitaet->getFetched('parentId')]] as [$typ, $id]) {
            if ($typ === 'Betreuter' && $id) {
                $ids[] = $id;
            } elseif ($typ === 'Case' && $id) {
                $ids[] = $this->entityManager->getEntityById('Case', $id)?->get('betreuterId');
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    public function aktualisieren(string $personId): void
    {
        $pdo = $this->entityManager->getPDO();
        $max = null;

        foreach (self::TYPEN as $tabelle) {
            // Kontaktnachweis: nur mit der Person (leer = Bestand vor 1.48), keine Aktennotizen (Plan 25)
            $nurPerson = $tabelle === 'meeting' ? "AND (a.mit_wem IS NULL OR a.mit_wem = 'mit der Person')
                  AND (a.kontaktart IS NULL OR a.kontaktart <> 'Aktennotiz')" : '';
            $sth = $pdo->prepare("SELECT MAX(a.date_start) FROM `$tabelle` a
                LEFT JOIN `case` c ON a.parent_type = 'Case' AND c.id = a.parent_id AND c.deleted = 0
                WHERE a.deleted = 0 AND a.status = 'Held' $nurPerson
                  AND ((a.parent_type = 'Betreuter' AND a.parent_id = :p) OR c.betreuter_id = :p)");
            $sth->execute(['p' => $personId]);
            $wert = $sth->fetchColumn();
            $max = $wert && (!$max || $wert > $max) ? $wert : $max;
        }

        $tag = $max ? (new DateTimeImmutable($max, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($this->config->get('timeZone') ?: 'UTC'))->format('Y-m-d') : null;

        // Nur das berechnete Feld, ohne Hooks und ohne Änderungsprotokoll
        $this->entityManager->getQueryExecutor()->execute(
            $this->entityManager->getQueryBuilder()->update()->in('Betreuter')
                ->set(['letzterKontakt' => $tag])->where(['id' => $personId])->build()
        );
    }

    /** Für alle Personen neu berechnen (Installation). */
    public function alle(): void
    {
        foreach ($this->entityManager->getRDBRepository('Betreuter')->select(['id'])->find() as $p) {
            $this->aktualisieren($p->getId());
        }
    }
}
