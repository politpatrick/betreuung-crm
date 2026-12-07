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
use Espo\Modules\Betreuung\Tools\Aufgaben\Aufgabenvorlagen;
use Espo\ORM\EntityManager;

/**
 * Aufgaben aus Vorlage (ADR 0001/0011):
 * GET /Betreuung/aufgabenvorlagen – aktive Vorlagen;
 * GET /Betreuung/person/:id/aufgaben?vorlageId= – vorgeschlagener und alle offenen Vorgänge der Person;
 * POST /Betreuung/person/:id/aufgaben {vorlageId, vorgangId?, neuerVorgang?} – Aufgaben anlegen.
 */
class AufgabenAusVorlage implements Action
{
    public function __construct(
        private Aufgabenvorlagen $aufgabenvorlagen,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('BetreuungAufgabenvorlage')) {
            throw new Forbidden();
        }

        if (!$request->getRouteParam('id')) {
            $liste = [];

            foreach ($this->entityManager->getRDBRepository('BetreuungAufgabenvorlage')->where(['aktiv' => true])->order('name')->find() as $v) {
                $liste[] = ['id' => $v->getId(), 'name' => (string) $v->get('name'), 'vorgangsart' => (string) $v->get('vorgangsart'),
                    'vorgangName' => (string) $v->get('vorgangName'), 'rolle' => (string) $v->get('rolle'),
                    'stammblattBereich' => (string) $v->get('stammblattBereich'), 'stammblattMerkmal' => (string) $v->get('stammblattMerkmal'),
                    'standardvorgangId' => (string) $v->get('standardvorgangId'),
                    'hinweise' => (string) $v->get('hinweise'), 'aufgaben' => array_column($this->aufgabenvorlagen->aufgabenZeilen((string) $v->get('aufgaben')), 'name')];
            }

            return ResponseComposer::json(['liste' => $liste]);
        }

        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));
        $daten = $request->getMethod() === 'GET' ? (object) $request->getQueryParams() : $request->getParsedBody();
        $vorlage = $this->entityManager->getEntityById('BetreuungAufgabenvorlage', (string) ($daten->vorlageId ?? ''));

        if (!$person) {
            throw new NotFound();
        }

        if (!$vorlage) {
            throw new BadRequest('Vorlage fehlt.');
        }

        if (!$this->acl->checkEntityRead($person) || !$this->acl->checkEntityRead($vorlage)) {
            throw new Forbidden();
        }

        if ($request->getMethod() === 'GET') {
            $vorschlag = $this->aufgabenvorlagen->vorschlag($person, $vorlage);
            $vorgaenge = [];

            foreach ($this->entityManager->getRDBRepository('Case')->where(['betreuterId' => $person->getId(), 'status!=' => 'Abgeschlossen'])
                ->order('name')->find() as $c) {
                $this->acl->checkEntityRead($c) && $vorgaenge[] = ['id' => $c->getId(), 'name' => (string) $c->get('name'),
                    'vorgangsart' => (string) $c->get('vorgangsart')];
            }

            return ResponseComposer::json(['vorschlag' => $vorschlag?->getId(), 'vorgaenge' => $vorgaenge]);
        }

        if (!$this->acl->checkScope('Task', 'create') || (!empty($daten->neuerVorgang) && !$this->acl->checkScope('Case', 'create'))) {
            throw new Forbidden();
        }

        $vorgang = !empty($daten->vorgangId) ? $this->entityManager->getEntityById('Case', (string) $daten->vorgangId) : null;

        if (!empty($daten->vorgangId) && (!$vorgang || !$this->acl->checkEntityRead($vorgang) || $vorgang->get('betreuterId') !== $person->getId())) {
            throw new BadRequest('Unbekannter Vorgang.');
        }

        $aufgaben = $this->aufgabenvorlagen->anwenden($person, $vorlage, $vorgang?->getId(), !empty($daten->neuerVorgang));

        return ResponseComposer::json(['aufgaben' => array_map(fn ($a) => $a->getId(), $aufgaben),
            'vorgangId' => $aufgaben && $aufgaben[0]->get('parentType') === 'Case' ? $aufgaben[0]->get('parentId') : null]);
    }
}
