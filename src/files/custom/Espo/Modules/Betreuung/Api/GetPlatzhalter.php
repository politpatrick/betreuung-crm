<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Api;

use Espo\Core\Api\Action;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Api\ResponseComposer;
use Espo\Modules\Betreuung\Tools\Brief\PlatzhalterUebersicht;

/**
 * GET Betreuung/platzhalter?betreuterId=…[&absender=…&empfaenger=…&vorgangId=…&stichtag=…] – Platzhalter mit Werten
 * dieser Person (Leserechte prüft BriefService).
 */
class GetPlatzhalter implements Action
{
    public function __construct(private PlatzhalterUebersicht $uebersicht) {}

    public function process(Request $request): Response
    {
        return ResponseComposer::json(['gruppen' => $this->uebersicht->fuerPerson((object) $request->getQueryParams())]);
    }
}
