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
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\ORM\EntityManager;

/**
 * Stammblatt-Merkmale eines Bereichs (?bereich=) der Person: Katalogzeilen mit Einträgen und eigene Merkmale.
 */
class GetMerkmale implements Action
{
    public function __construct(
        private Stammblatt $stammblatt,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));

        if (!$person) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($person) || !$this->acl->checkScope('BetreuungMerkmal')) {
            throw new Forbidden();
        }

        $bereich = (string) $request->getQueryParam('bereich');

        if (!in_array($bereich, array_column($this->stammblatt->bereiche(), 'name'), true)) {
            throw new BadRequest('Unbekannter Bereich.');
        }

        $defs = array_values(array_filter($this->stammblatt->bereiche(), fn ($b) => $b['name'] === $bereich))[0] ?? [];

        return ResponseComposer::json(['zeilen' => $this->stammblatt->zeilen($person->getId(), $bereich),
            'darstellung' => (string) ($defs['darstellung'] ?? 'tabelle')]);
    }
}
