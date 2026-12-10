<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\InjectableFactory;
use Espo\Core\Utils\Log;
use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;
use Throwable;

/**
 * Abrechnungsentwürfe neu berechnen (Anschriften wie im Brief, siehe Adressbuch/Anschrift); ein Fehler bricht die
 * Installation nicht ab.
 */
class Abrechnungsentwuerfe implements Schritt
{
    public function __construct(
        private InjectableFactory $factory,
        private Log $log,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        try {
            $this->factory->create(AbrechnungService::class)->aktualisiereEntwuerfe([]);
        } catch (Throwable $e) {
            $this->log->warning('Betreuung: Abrechnungsentwürfe nicht neu berechnet: ' . $e->getMessage());
        }
    }
}
