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
use Espo\Modules\Betreuung\Tools\Archiv\Archiv;

/**
 * GET Betreuung/archiv/woerter?q= – Wortvorschläge aus dem Suchindex von paperless (nur für Administratoren).
 */
class GetArchivWoerter implements Action
{
    public function __construct(private Archiv $archiv) {}

    public function process(Request $request): Response
    {
        return ResponseComposer::json($this->archiv->woerter((string) $request->getQueryParam('q')));
    }
}
