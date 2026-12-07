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
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte as BeteiligteTool;
use Espo\Modules\Betreuung\Tools\Stammblatt\Zeilenbeteiligte;
use Espo\ORM\EntityManager;

/**
 * Beteiligte einer Person (Rollen in der Akte): GET liste; POST {typ, id, rolle, zusatz, aktenzeichen, notfallkontakt,
 * informiertAm, rueckmeldungAm} verknüpft bzw. ändert; DELETE ?typ=&id= löst die Verknüpfung.
 * Ändern braucht Bearbeitungsrecht an der Person und Leserecht am Beteiligten.
 */
class Beteiligte implements Action
{
    public function __construct(
        private BeteiligteTool $beteiligte,
        private Zeilenbeteiligte $zeilenbeteiligte,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));

        if (!$person) {
            throw new NotFound();
        }

        if ($request->getMethod() === 'GET') {
            if (!$this->acl->checkEntityRead($person)) {
                throw new Forbidden();
            }

            return ResponseComposer::json(['liste' => $this->beteiligte->liste($person->getId())]);
        }

        if (!$this->acl->checkEntityEdit($person)) {
            throw new Forbidden();
        }

        $daten = $request->getMethod() === 'DELETE' ? (object) $request->getQueryParams() : $request->getParsedBody();
        $typ = (string) ($daten->typ ?? '');
        $id = (string) ($daten->id ?? '');
        $ziel = isset(BeteiligteTool::LINKS[$typ]) && $id !== '' ? $this->entityManager->getEntityById($typ, $id) : null;

        if (!$ziel) {
            throw new BadRequest('Institution bzw. Kontaktperson fehlt.');
        }

        if (!$this->acl->checkEntityRead($ziel)) {
            throw new Forbidden();
        }

        $request->getMethod() === 'DELETE'
            ? $this->beteiligte->entfernen($person, $typ, $id)
            : $this->zeilenbeteiligte->setzenUndAbgleichen($person, $typ, $id, get_object_vars($daten));

        return ResponseComposer::json(['liste' => $this->beteiligte->liste($person->getId())]);
    }
}
