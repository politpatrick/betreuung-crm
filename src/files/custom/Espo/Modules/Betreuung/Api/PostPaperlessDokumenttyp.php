<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Api;

use Espo\Core\Acl;
use Espo\Core\Api\Action;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Api\ResponseComposer;
use Espo\Core\Exceptions\Forbidden;
use Espo\Modules\Betreuung\Tools\Paperless\DokumenttypAbgleich;

/**
 * Neuen Dokumenttyp in paperless anlegen (aus dem Suchfeld am Dokument).
 */
class PostPaperlessDokumenttyp implements Action
{
    public function __construct(private DokumenttypAbgleich $abgleich, private Acl $acl) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('Document', 'edit')) {
            throw new Forbidden();
        }

        return ResponseComposer::json(['name' => $this->abgleich->anlegen((string) ($request->getParsedBody()->name ?? ''))]);
    }
}
