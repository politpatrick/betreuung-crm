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
use Espo\Modules\Betreuung\Tools\Posteingang\Auswahl;

class PostPaperlessOption implements Action
{
    public function __construct(private Auswahl $service) {}

    public function process(Request $request): Response
    {
        $data = $request->getParsedBody();

        return ResponseComposer::json(
            $this->service->createOption((string) ($data->art ?? ''), (string) ($data->name ?? ''), (string) ($data->typ ?? 'Account'), isset($data->accountId) ? (string) $data->accountId : null)
        );
    }
}
