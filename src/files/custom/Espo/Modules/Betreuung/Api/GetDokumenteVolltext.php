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
 * GET Betreuung/dokumente/volltext?q=…&seite=1[&betreuterId=…|&vorgangId=…] – Volltextsuche im Inhalt aller Dokumente
 * (paperless), mit Bezug nur in denen der Person bzw. des Vorgangs. &art=nurPaperless mit Bezug: Dokumente nur in paperless.
 */
class GetDokumenteVolltext implements Action
{
    public function __construct(private Volltext $volltext, private Acl $acl) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('Document', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        // Bezug: Person (betreuterId) oder Vorgang (vorgangId), sonst alle Dokumente
        $scope = $request->getQueryParam('betreuterId') ? 'Betreuter' : ($request->getQueryParam('vorgangId') ? 'Case' : null);
        $id = $request->getQueryParam('betreuterId') ?: $request->getQueryParam('vorgangId');

        if ($request->getQueryParam('art') === 'nurPaperless') {
            return ResponseComposer::json(['liste' => $scope ? $this->volltext->nurInPaperless($scope, (string) $id) : []]);
        }

        // Reiter „Dokumente“ an Person bzw. Vorgang: Treffer grenzen die Liste ein
        return ResponseComposer::json($scope ? $this->volltext->treffer((string) $request->getQueryParam('q'), $scope, (string) $id)
            : ['enabled' => true, 'ids' => [], 'stellen' => [], 'nurPaperless' => []]);
    }
}
