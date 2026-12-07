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
use Espo\Modules\Betreuung\Tools\Angaben\Angaben;

/**
 * GET Betreuung/angaben/vorschlaege?art=…&q=… – Vorschläge für die Bezeichnung einer Angabe (Diagnosen: ICD-10-GM).
 */
class GetAngabenVorschlaege implements Action
{
    public function __construct(private Angaben $angaben, private Acl $acl) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('BetreuungAngabe', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        $art = (string) $request->getQueryParam('art');

        return ResponseComposer::json([
            'liste' => $this->angaben->vorschlaege($art, mb_substr((string) $request->getQueryParam('q'), 0, 100)),
            'quelle' => $art === 'diagnose' ? $this->angaben->icdQuelle() : '',
        ]);
    }
}
