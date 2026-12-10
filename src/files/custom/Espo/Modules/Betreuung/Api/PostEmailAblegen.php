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
use Espo\Modules\Betreuung\Tools\Email\Ablage;
use Espo\ORM\EntityManager;

/**
 * POST Betreuung/email/ablegen {name, inhalt (Base64), betreuterId, vorgangId?} – E-Mail per Drag-and-Drop (Plan 35).
 */
class PostEmailAblegen implements Action
{
    private const HOECHSTENS = 30 * 1024 * 1024;

    public function __construct(
        private Ablage $ablage,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $d = $request->getParsedBody();
        $person = $this->entityManager->getEntityById('Betreuter', (string) ($d->betreuterId ?? '')) ?? throw new NotFound();
        $vorgang = !empty($d->vorgangId) ? $this->entityManager->getEntityById('Case', (string) $d->vorgangId) : null;

        if (!$this->acl->checkEntityRead($person) || !$this->acl->checkScope('Email', Acl\Table::ACTION_CREATE)
            || ($vorgang && (!$this->acl->checkEntityRead($vorgang) || $vorgang->get('betreuterId') !== $person->getId()))) {
            throw new Forbidden();
        }

        $inhalt = base64_decode((string) ($d->inhalt ?? ''), true);

        if ($inhalt === false || $inhalt === '' || strlen($inhalt) > self::HOECHSTENS) {
            throw new BadRequest('Die Datei ist leer, beschädigt oder größer als 30 MB.');
        }

        return ResponseComposer::json($this->ablage->ablegen((string) ($d->name ?? 'E-Mail.eml'), $inhalt, $person->getId(), $vorgang?->getId()));
    }
}
