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
 * POST Betreuung/archiv/:id/editor – Dokument des Büros zum Öffnen im Editor (legt es bei Bedarf an).
 */
class PostArchivEditor implements Action
{
    public function __construct(private Archiv $archiv) {}

    public function process(Request $request): Response
    {
        return ResponseComposer::json($this->archiv->editorDokument((int) $request->getRouteParam('id')));
    }
}
