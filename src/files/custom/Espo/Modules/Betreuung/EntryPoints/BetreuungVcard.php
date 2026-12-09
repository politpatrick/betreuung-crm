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
use Espo\Modules\Betreuung\Tools\Kalender\Vcard;

/**
 * ?entryPoint=betreuungVcard&id=<Person> – Beteiligte der Person als vCard-Datei (Plan 2c.13).
 */
class BetreuungVcard implements EntryPoint
{
    public function __construct(private Vcard $vcard) {}

    public function run(Request $request, Response $response): void
    {
        [$datei, $inhalt] = $this->vcard->fuer((string) $request->getQueryParam('id'));

        $response
            ->setHeader('Content-Type', 'text/vcard; charset=utf-8')
            ->setHeader('Content-Disposition', "attachment; filename=\"$datei\"")
            ->setHeader('Cache-Control', 'no-store')
            ->writeBody($inhalt);
    }
}
