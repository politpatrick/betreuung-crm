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
use Espo\Modules\Betreuung\Tools\Finanzen\Ueberblick;
use Espo\ORM\EntityManager;

/**
 * „Finanzen auf einen Blick“ einer betreuten Person zum heutigen Tag.
 */
class GetFinanzueberblick implements Action
{
    public function __construct(
        private Ueberblick $ueberblick,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));

        if (!$person) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($person) || !$this->acl->checkScope('BetreuungZahlung') || !$this->acl->checkScope('BetreuungVermoegen')) {
            throw new Forbidden();
        }

        return ResponseComposer::json($this->ueberblick->fuer($person, date('Y-m-d')));
    }
}
