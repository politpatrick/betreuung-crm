<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\ORM\EntityManager;

/**
 * Halbjährliche Meldung an die Stammbehörde (BtOG) als Büro-Aufgabe – einmal anlegen, danach entstehen Folgefristen.
 */
class Stammbehoerde implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $em = $this->entityManager;

        // Halbjährliche Meldung an die Stammbehörde (BtOG) als Büro-Aufgabe – einmal anlegen, danach Folgefristen
        if (!$em->getRDBRepository('Task')->where(['fristart' => 'Meldung an die Stammbehörde'])->findOne()) {
            $admin = $em->getRDBRepository('User')->where(['type' => 'admin', 'isActive' => true])->findOne();
            $em->createEntity('Task', [
                'name' => 'Meldung an die Stammbehörde',
                'fristart' => 'Meldung an die Stammbehörde',
                'status' => 'Not Started',
                'dateEndDate' => date('n') < 7 ? date('Y') . '-07-01' : (date('Y') + 1) . '-01-01',
                'assignedUserId' => $admin?->getId(),
                'description' => 'Bestandsliste zum Stichtag erstellen (Betreute Personen → Bestandsliste) und mit den Angaben zum '
                    . 'Tätigkeitsumfang an die Stammbehörde (Betreuungsbehörde) senden. Termin nach Vorgabe der Behörde anpassen; '
                    . 'nach Erledigung entsteht die nächste Meldung ein halbes Jahr später.',
            ]);
        }
    }
}
