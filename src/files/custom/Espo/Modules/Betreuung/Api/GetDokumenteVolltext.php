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
use Espo\Modules\Betreuung\Tools\Dokumente\Volltext;

/**
 * GET Betreuung/dokumente/volltext?q=…&seite=1 – Volltextsuche im Inhalt aller Dokumente (paperless).
 */
class GetDokumenteVolltext implements Action
{
    public function __construct(private Volltext $volltext, private Acl $acl) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('Document', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        return ResponseComposer::json($this->volltext->suche((string) $request->getQueryParam('q'), (int) ($request->getQueryParam('seite') ?? 1)));
    }
}
