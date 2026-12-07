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
use Espo\Modules\Betreuung\Tools\Vorgaenge\Standardvorgaenge;
use Espo\ORM\EntityManager;

/**
 * GET /Betreuung/vorgang/:id/stammdaten – Stammblatt-Zeilen, Felder und Beteiligte zum Standardvorgang des Vorgangs.
 * Braucht Leserecht an Vorgang und Person.
 */
class GetVorgangStammdaten implements Action
{
    public function __construct(
        private Standardvorgaenge $standardvorgaenge,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $case = $this->entityManager->getEntityById('Case', (string) $request->getRouteParam('id'));

        if (!$case) {
            throw new NotFound();
        }

        $person = $case->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $case->get('betreuterId')) : null;

        if (!$this->acl->checkEntityRead($case) || ($person && !$this->acl->checkEntityRead($person))) {
            throw new Forbidden();
        }

        return ResponseComposer::json($this->standardvorgaenge->stammdaten($case));
    }
}
