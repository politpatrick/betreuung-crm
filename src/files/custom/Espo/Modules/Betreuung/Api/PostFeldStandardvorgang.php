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
use Espo\Core\Exceptions\NotFound;
use Espo\Modules\Betreuung\Tools\Felder\EigeneFelder;
use Espo\ORM\EntityManager;

/**
 * POST Betreuung/feld/:id/standardvorgang – Standardvorgang aus einem eigenen Feld (nur Administratoren).
 */
class PostFeldStandardvorgang implements Action
{
    public function __construct(
        private EigeneFelder $felder,
        private EntityManager $entityManager,
    ) {}

    public function process(Request $request): Response
    {
        $feld = $this->entityManager->getEntityById('BetreuungFeld', (string) $request->getRouteParam('id')) ?? throw new NotFound();

        return ResponseComposer::json(['id' => $this->felder->standardvorgang($feld)->getId()]);
    }
}
