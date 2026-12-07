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
use Espo\Modules\Betreuung\Tools\Vorgaenge\Vorgangsvorlagen;
use Espo\ORM\EntityManager;

/**
 * GET: aktive Vorgangsvorlagen (für die Auswahl); POST /Betreuung/person/:id/vorgang {vorlageId}: Vorgang aus Vorlage
 * anlegen – braucht Leserecht an Person und Vorlage und das Recht, Vorgänge anzulegen.
 */
class VorgangAusVorlage implements Action
{
    public function __construct(
        private Vorgangsvorlagen $vorgangsvorlagen,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        if ($request->getMethod() === 'GET') {
            if (!$this->acl->checkScope('BetreuungVorgangsvorlage')) {
                throw new Forbidden();
            }

            $liste = [];

            foreach ($this->entityManager->getRDBRepository('BetreuungVorgangsvorlage')->where(['aktiv' => true])->order('name')->find() as $v) {
                $liste[] = ['id' => $v->getId(), 'name' => (string) $v->get('name'), 'vorgangsart' => (string) $v->get('vorgangsart'),
                    'stammblattBereich' => (string) $v->get('stammblattBereich'), 'stammblattMerkmal' => (string) $v->get('stammblattMerkmal'),
                    'rolle' => (string) $v->get('rolle'), 'hinweise' => (string) $v->get('hinweise')];
            }

            return ResponseComposer::json(['liste' => $liste]);
        }

        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));
        $vorlage = $this->entityManager->getEntityById('BetreuungVorgangsvorlage', (string) ($request->getParsedBody()->vorlageId ?? ''));

        if (!$person || !$vorlage) {
            throw $person ? new BadRequest('Vorlage fehlt.') : new NotFound();
        }

        if (!$this->acl->checkEntityRead($person) || !$this->acl->checkEntityRead($vorlage) || !$this->acl->checkScope('Case', 'create')) {
            throw new Forbidden();
        }

        return ResponseComposer::json(['id' => $this->vorgangsvorlagen->anlegen($person, $vorlage)->getId()]);
    }
}
