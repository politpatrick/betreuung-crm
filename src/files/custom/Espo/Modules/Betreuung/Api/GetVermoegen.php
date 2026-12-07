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
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Modules\Betreuung\Tools\Vermoegen\Vermoegen;
use Espo\ORM\EntityManager;

/**
 * Vermögen einer betreuten Person zum Stichtag (?stichtag=, Standard heute): Posten mit letztem Stand, Summen.
 */
class GetVermoegen implements Action
{
    public function __construct(
        private Vermoegen $vermoegen,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));

        if (!$person) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($person) || !$this->acl->checkScope('BetreuungVermoegen')) {
            throw new Forbidden();
        }

        $stichtag = (string) ($request->getQueryParam('stichtag') ?: date('Y-m-d'));

        if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $stichtag)) {
            throw new BadRequest('Stichtag im Format JJJJ-MM-TT.');
        }

        return ResponseComposer::json($this->vermoegen->stand($person->getId(), $stichtag) + ['stichtag' => $stichtag]);
    }
}
