<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Modules\Betreuung\Tools\Finanzen\Leistungsart;

/**
 * Vorhandene Einnahmen ohne Leistungsart (1.46.4) nach dem Namen einordnen, nur wenn eindeutig.
 */
class Leistungsarten implements Schritt
{
    public function __construct(private Leistungsart $leistungsart) {}

    public function ausfuehren(string $dateien): void
    {
        $this->leistungsart->bestand();
    }
}
