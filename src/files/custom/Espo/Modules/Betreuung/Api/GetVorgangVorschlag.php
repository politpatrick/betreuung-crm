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
use Espo\Modules\Betreuung\Tools\Posteingang\Eingang;

class GetVorgangVorschlag implements Action
{
    public function __construct(private Eingang $service) {}

    public function process(Request $request): Response
    {
        return ResponseComposer::json(['vorschlag' => $this->service->vorgangVorschlag(
            (string) $request->getQueryParam('betreuterId'),
            (string) $request->getQueryParam('absender'),
            $request->getQueryParam('ansprechpartnerId') ?: null
        )]);
    }
}
