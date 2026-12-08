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
use Espo\Modules\Betreuung\Tools\Unterwegs\Unterwegs as Werkzeug;

/**
 * Unterwegs (Plan 2c.12): GET Betreuung/unterwegs/suche?q=…, GET Betreuung/unterwegs/person/:id,
 * POST Betreuung/unterwegs/person/:id/kontakt – je nach Route.
 */
class Unterwegs implements Action
{
    public function __construct(private Werkzeug $werkzeug, private Acl $acl) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('Betreuter', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        $id = (string) $request->getRouteParam('id');

        return ResponseComposer::json(match (true) {
            $id === '' => ['liste' => $this->werkzeug->suche((string) $request->getQueryParam('q'))],
            $request->getMethod() === 'POST' => ['id' => $this->werkzeug->kontakt($id, $request->getParsedBody())],
            default => $this->werkzeug->person($id),
        });
    }
}
