<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\EntryPoints;

use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\EntryPoint\EntryPoint;
use Espo\Core\EntryPoint\Traits\NoAuth;
use Espo\Core\Exceptions\NotFound;
use Espo\Modules\Betreuung\Tools\Kalender\KalenderAbo;

/**
 * ?entryPoint=betreuungKalender&t=<Schlüssel> – Kalender-Abo (ICS) ohne Anmeldung; der Schlüssel ist der Zugang (Plan 2c.13).
 */
class BetreuungKalender implements EntryPoint
{
    use NoAuth;

    public function __construct(private KalenderAbo $abo) {}

    public function run(Request $request, Response $response): void
    {
        $ics = $this->abo->ics((string) $request->getQueryParam('t')) ?? throw new NotFound();

        $response
            ->setHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->setHeader('Content-Disposition', 'inline; filename="betreuung.ics"')
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('X-Robots-Tag', 'noindex')
            ->writeBody($ics);
    }
}
