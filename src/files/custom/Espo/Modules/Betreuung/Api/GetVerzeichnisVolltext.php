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
use Espo\Modules\Betreuung\Tools\Verzeichnis\Volltext;

/**
 * Volltext im Verzeichnis: GET Betreuung/verzeichnis/volltext?scope=<Bereich>&q=<Wörter> → Ids und Stellen der Treffer.
 */
class GetVerzeichnisVolltext implements Action
{
    public function __construct(private Volltext $volltext) {}

    public function process(Request $request): Response
    {
        return ResponseComposer::json($this->volltext->suche((string) $request->getQueryParam('scope'), (string) $request->getQueryParam('q')));
    }
}
