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
use Espo\Modules\Betreuung\Tools\Erstgespraech\Erstgespraech;
use Espo\ORM\EntityManager;

/**
 * POST Betreuung/person/:id/erstgespraech – Erstgespräch speichern (Akte, Termin, Akut-Aufgaben, nächster Termin).
 */
class PostErstgespraech implements Action
{
    public function __construct(
        private Erstgespraech $erstgespraech,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));

        if (!$person) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityEdit($person) || !$this->acl->checkScope('Meeting', Acl\Table::ACTION_CREATE)
            || !$this->acl->checkScope('Task', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, das Erstgespräch zu speichern.');
        }

        return ResponseComposer::json($this->erstgespraech->speichern($person, $request->getParsedBody()));
    }
}
