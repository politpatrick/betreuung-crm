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
use Espo\Modules\Betreuung\Tools\Akte\Aktenauszug;
use Espo\ORM\EntityManager;

/**
 * POST Betreuung/person/:id/aktenauszug {bereiche, stichtag} – Aktenauszug als PDF-Dokument (intern) bei der Person.
 */
class PostAktenauszug implements Action
{
    public function __construct(
        private Aktenauszug $auszug,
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
        $bereiche = array_values(array_intersect(array_keys(Aktenauszug::BEREICHE), (array) ($d->bereiche ?? [])));
        $stichtag = (string) ($d->stichtag ?? '') ?: null;

        if (!$bereiche || $stichtag !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $stichtag)) {
            throw new BadRequest('Bitte mindestens einen Bereich wählen.');
        }

        return ResponseComposer::json(['id' => $this->auszug->erstellen($person, $bereiche, $stichtag)->getId()]);
    }
}
