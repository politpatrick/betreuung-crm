<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\InjectableFactory;
use Espo\Modules\Betreuung\Tools\Onlyoffice\CspFreigabe;

/**
 * ONLYOFFICE: Editor-Skript des Document Servers in der Content-Security-Policy erlauben.
 */
class OnlyofficeFreigabe implements Schritt
{
    public function __construct(
        private InjectableFactory $factory,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $this->factory->create(CspFreigabe::class)->freigeben();
    }
}
