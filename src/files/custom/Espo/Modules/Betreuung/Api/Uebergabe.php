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
use Espo\Modules\Betreuung\Tools\Vertretung\Uebergabe as Werkzeug;
use Espo\ORM\EntityManager;

/**
 * GET Betreuung/vertretung/:id/uebergabe – Übergabebericht; POST – als PDF-Dokument ablegen (Plan 29).
 */
class Uebergabe implements Action
{
    public function __construct(
        private Werkzeug $uebergabe,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $v = $this->entityManager->getEntityById('BetreuungVertretung', (string) $request->getRouteParam('id'));

        if (!$v) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($v)) {
            throw new Forbidden();
        }

        if ($request->getMethod() !== 'POST') {
            return ResponseComposer::json($this->uebergabe->bericht($v));
        }

        if (!$this->acl->checkScope('Document', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, Dokumente anzulegen.');
        }

        $doc = $this->uebergabe->erstellen($v);

        return ResponseComposer::json(['dokumentId' => $doc->getId(), 'name' => $doc->get('name')]);
    }
}
