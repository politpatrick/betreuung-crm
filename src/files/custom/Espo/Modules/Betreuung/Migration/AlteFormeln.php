<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\Utils\Log;

/**
 * Seit 1.9 legt PHP die Berichtsfristen an (Tools/Fristen/Berichtsfristen). Eine eigene Formel mit dem alten Block
 * würde Fristen doppelt anlegen – melden statt still ändern.
 */
class AlteFormeln implements Schritt
{
    public function __construct(
        private Log $log,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        foreach (['Betreuter', 'Task'] as $scope) {
            $eigene = 'custom/Espo/Custom/Resources/metadata/formula/' . $scope . '.json';

            if (is_file($eigene) && str_contains((string) file_get_contents($eigene), '[betreuung-setup]')) {
                $this->log->warning("Betreuung: $eigene enthält noch die "
                    . 'Fristen-Formel der Erweiterung; Fristen entstehen jetzt in PHP. Block dort entfernen, sonst doppelte Aufgaben.');
            }
        }
    }
}
