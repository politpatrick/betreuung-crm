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
 * Vorgänge aus Stammdaten: GET /Betreuung/person/:id/vorgaenge – Standardvorgänge mit Gründen und vorhandenen Vorgängen;
 * POST {standardvorgangIds} – die gewählten anlegen (vorhandene werden übersprungen).
 */
class VorgaengeAusStammdaten implements Action
{
    public function __construct(
        private Standardvorgaenge $standardvorgaenge,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));

        if (!$person) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($person) || !$this->acl->checkScope('BetreuungStandardvorgang')) {
            throw new Forbidden();
        }

        $vorschlaege = $this->standardvorgaenge->vorschlaege($person);

        if ($request->getMethod() === 'GET') {
            return ResponseComposer::json(['liste' => $vorschlaege]);
        }

        if (!$this->acl->checkScope('Case', 'create')) {
            throw new Forbidden();
        }

        $gewaehlt = array_map('strval', (array) ($request->getParsedBody()->standardvorgangIds ?? []));
        $angelegt = [];

        foreach ($vorschlaege as $v) {
            if (!in_array($v['id'], $gewaehlt, true) || $v['vorhanden']) {
                continue;
            }

            $case = $this->standardvorgaenge->anlegen($person, $this->entityManager->getEntityById('BetreuungStandardvorgang', $v['id']));
            $angelegt[] = ['id' => $case->getId(), 'name' => (string) $case->get('name')];
        }

        return ResponseComposer::json(['angelegt' => $angelegt]);
    }
}
