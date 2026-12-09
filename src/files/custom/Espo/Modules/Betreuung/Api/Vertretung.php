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
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Vertretung\Vertretungen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Vertretung (Plan 14d), je nach Route:
 * GET Betreuung/vertretung/:id/aufgaben – offene Aufgaben der vertretenen Person bis zum Ende (Panel)
 * GET Betreuung/vertretung/meine – laufende Vertretungen der angemeldeten Person mit ihren Aufgaben (Dashlet)
 */
class Vertretung implements Action
{
    public function __construct(
        private Vertretungen $vertretungen,
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
    ) {}

    public function process(Request $request): Response
    {
        if (str_ends_with($request->getResourcePath(), '/meine')) {
            return ResponseComposer::json(array_map(fn ($v) => $v + ['aufgaben' => $this->aufgaben(
                $this->entityManager->getEntityById('BetreuungVertretung', $v['id']))], $this->vertretungen->fuer($this->user)));
        }

        $v = $this->entityManager->getEntityById('BetreuungVertretung', (string) $request->getRouteParam('id')) ?? throw new NotFound();

        if (!$this->acl->checkEntityRead($v)) {
            throw new Forbidden();
        }

        return ResponseComposer::json($this->aufgaben($v));
    }

    /** @return list<array<string, mixed>> */
    private function aufgaben(?Entity $v): array
    {
        $liste = [];

        foreach ($v ? $this->vertretungen->aufgaben($v) : [] as $a) {
            if (!$this->acl->checkEntityRead($a)) {
                continue;
            }

            $person = $a->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $a->get('betreuterId')) : null;
            $liste[] = ['id' => $a->getId(), 'name' => (string) $a->get('name'), 'faellig' => $a->get('dateEndDate') ?: substr((string) $a->get('dateEnd'), 0, 10),
                'personId' => $person?->getId(), 'person' => $person?->get('name'), 'fristart' => $a->get('fristart')];
        }

        return $liste;
    }
}
