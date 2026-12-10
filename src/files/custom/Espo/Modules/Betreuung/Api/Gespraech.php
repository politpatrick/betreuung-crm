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
use Espo\Modules\Betreuung\Tools\Gespraeche\Gespraech as Werkzeug;
use Espo\ORM\EntityManager;

/**
 * GET Betreuung/person/:id/gespraech/:leitfaden – Leitfaden mit den aktuellen Angaben der Person;
 * POST – Ergebnis speichern (Personenfelder, Einschätzungen, Kontaktnachweis).
 */
class Gespraech implements Action
{
    public function __construct(
        private Werkzeug $gespraech,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getRouteParam('id'));
        $leitfaden = (string) $request->getRouteParam('leitfaden');

        if (!$person || !isset(Werkzeug::LEITFADEN[$leitfaden])) {
            throw new NotFound();
        }

        if ($request->getMethod() !== 'POST') {
            if (!$this->acl->checkEntityRead($person)) {
                throw new Forbidden();
            }

            return ResponseComposer::json($this->gespraech->leitfaden($leitfaden, $person));
        }

        $d = $request->getParsedBody();

        // Jahresbericht-Gespräch legt nur den Kontaktnachweis an; Stammdaten ändern die Person und ihre Einschätzungen
        $darf = $leitfaden === 'jahresbericht'
            ? $this->acl->checkEntityRead($person) && $this->acl->checkScope('Meeting', Acl\Table::ACTION_CREATE)
            : $this->acl->checkEntityEdit($person) && $this->acl->checkScope('BetreuungMerkmal', Acl\Table::ACTION_CREATE)
                && (!isset($d->kontakt) || $this->acl->checkScope('Meeting', Acl\Table::ACTION_CREATE))
                && (empty($d->kontaktnachweisId) || ($m = $this->entityManager->getEntityById('Meeting', (string) $d->kontaktnachweisId))
                    && $this->acl->checkEntityEdit($m));

        if (!$darf) {
            throw new Forbidden('Keine Berechtigung, das Gespräch zu speichern.');
        }

        return ResponseComposer::json($this->gespraech->speichern($person, $leitfaden, $d));
    }
}
