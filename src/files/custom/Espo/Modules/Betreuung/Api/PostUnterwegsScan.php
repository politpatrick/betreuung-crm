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
use Espo\Core\Exceptions\NotFound;
use Espo\Modules\Betreuung\Tools\Unterwegs\Scan;
use Espo\ORM\EntityManager;

/**
 * POST Betreuung/unterwegs/person/:id/scan {seiten: [JPEG Base64], titel} – Dokumentenscan ablegen (Plan 27).
 */
class PostUnterwegsScan implements Action
{
    public function __construct(
        private Scan $scan,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id')) ?? throw new NotFound();

        if (!$this->acl->checkEntityRead($person) || !$this->acl->checkScope('Document', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        $d = $request->getParsedBody();

        return ResponseComposer::json($this->scan->ablegen($person, array_values((array) ($d->seiten ?? [])), (string) ($d->titel ?? '')));
    }
}
