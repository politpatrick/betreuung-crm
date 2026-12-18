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
 * GET Betreuung/archiv/:id/:teil – Verlauf (verlauf) oder Vorschläge von paperless (vorschlaege) zu einem Dokument;
 * getrennt geladen, damit das Dokument selbst schnell erscheint.
 */
class GetArchivTeil implements Action
{
    public function __construct(private Archiv $archiv) {}

    public function process(Request $request): Response
    {
        $id = (int) $request->getRouteParam('id');

        return ResponseComposer::json(match ($request->getRouteParam('teil')) {
            'verlauf' => $this->archiv->verlauf($id),
            'vorschlaege' => $this->archiv->vorschlaege($id),
            default => throw new \Espo\Core\Exceptions\NotFound(),
        });
    }
}
