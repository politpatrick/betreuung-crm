<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\ORM\EntityManager;

/**
 * Geplante Jobs der Erweiterung, nur wenn es sie noch nicht gibt (Zeitplan danach von Hand änderbar).
 */
class Jobs implements Schritt
{
    public function __construct(private EntityManager $entityManager) {}

    public function ausfuehren(string $dateien): void
    {
        $entityManager = $this->entityManager;

        // Sicherheitsnetz für den Fristen-Webhook (holt Fristen nach, wenn EspoCRM nicht erreichbar war);
        // täglich fällige Vergütungsanträge und abgelaufene Aufbewahrungsfristen.
        $jobs = [
            'BetreuungFristenNachholen' => ['Betreuung: Widerspruchsfristen nachholen', '*/15 * * * *'],
            'BetreuungVerguetungFristen' => ['Betreuung: Vergütungsanträge fällig', '30 6 * * *'],
            'BetreuungLoeschfristen' => ['Betreuung: Aufbewahrungsfristen', '45 6 * * *'],
            'BetreuungVertretungen' => ['Betreuung: Vertretungen beginnen und beenden', '5 0 * * *'],
            'BetreuungEmailArchiv' => ['Betreuung: E-Mails in paperless ablegen', '*/5 * * * *'],
            'BetreuungDokumenttypAbgleich' => ['Betreuung: Dokumenttypen mit paperless abgleichen', '20 2 * * *'],
        ];

        foreach ($jobs as $job => [$name, $scheduling]) {
            if (!$entityManager->getRDBRepository('ScheduledJob')->where(['job' => $job])->findOne()) {
                $entityManager->createEntity('ScheduledJob', [
                    'name' => $name,
                    'job' => $job,
                    'status' => 'Active',
                    'scheduling' => $scheduling,
                ]);
            }
        }
    }
}
