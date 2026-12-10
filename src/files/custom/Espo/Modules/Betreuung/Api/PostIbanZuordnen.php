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
use Espo\Modules\Betreuung\Tools\Finanzen\IbanZuordnung;
use Espo\ORM\EntityManager;

/**
 * POST Betreuung/iban/zuordnen {iban, typ: Account|Contact, id} – IBAN an den Eintrag hängen, Buchungen zuordnen (Plan 28).
 */
class PostIbanZuordnen implements Action
{
    public function __construct(
        private IbanZuordnung $zuordnung,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $d = $request->getParsedBody();
        $typ = (string) ($d->typ ?? '');

        if (!in_array($typ, ['Account', 'Contact'], true)) {
            throw new BadRequest('Nur Institutionen und Kontakte.');
        }

        $eintrag = $this->entityManager->getEntityById($typ, (string) ($d->id ?? '')) ?? throw new NotFound();

        if (!$this->acl->checkEntityEdit($eintrag)) {
            throw new Forbidden();
        }

        return ResponseComposer::json(['buchungen' => $this->zuordnung->zuordnen((string) ($d->iban ?? ''), $eintrag)]);
    }
}
