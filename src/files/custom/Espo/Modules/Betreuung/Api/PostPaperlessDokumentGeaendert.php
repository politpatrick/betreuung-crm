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
use Espo\Modules\Betreuung\Tools\Fristen\WebhookService;
use Espo\Modules\Betreuung\Tools\Paperless\DokumenttypAbgleich;

/**
 * Webhook aus paperless (Arbeitsablauf „EspoCRM: Dokumenttyp“): ein Dokument wurde geändert.
 */
class PostPaperlessDokumentGeaendert implements Action
{
    public function __construct(private DokumenttypAbgleich $abgleich) {}

    public function process(Request $request): Response
    {
        return ResponseComposer::json($this->abgleich->webhook($request->getHeader(WebhookService::HEADER), $request->getParsedBody()));
    }
}
