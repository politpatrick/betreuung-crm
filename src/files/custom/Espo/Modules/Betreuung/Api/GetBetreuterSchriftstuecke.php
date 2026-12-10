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
use Espo\Core\Exceptions\BadRequest;
use Espo\Modules\Betreuung\Tools\Posteingang\Schriftstuecke;

class GetBetreuterSchriftstuecke implements Action
{
    public function __construct(private Schriftstuecke $service) {}

    public function process(Request $request): Response
    {
        $id = (string) $request->getRouteParam('id');

        if ($id === '') {
            throw new BadRequest();
        }

        return ResponseComposer::json($this->service->getPersonDocuments(
            $id,
            (string) $request->getQueryParam('suche'),
            (int) ($request->getQueryParam('seite') ?? 1)
        ));
    }
}
