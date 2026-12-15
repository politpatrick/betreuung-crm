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
use Espo\Modules\Betreuung\Tools\Auswertung\Auswertung as Tool;

/** GET Betreuung/auswertung?von&bis[&team&benutzer&gliederung=team] – Auswertungen (Plan 14a); Standard: laufendes Jahr bis heute. */
class Auswertung implements Action
{
    public function __construct(
        private Tool $auswertung,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('Betreuter', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        $datum = function (string $name, string $standard) use ($request) {
            $w = (string) $request->getQueryParam($name);

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $w) ? $w : $standard;
        };
        $von = $datum('von', date('Y') . '-01-01');
        $bis = $datum('bis', date('Y-m-d'));

        if ($bis < $von) {
            throw new BadRequest('„bis“ liegt vor „von“.');
        }

        // Eingrenzen und Gliedern (wirkt nur für Admins und Büro – das entscheidet die Auswertung)
        return ResponseComposer::json($this->auswertung->daten($von, $bis, [
            'team' => (string) $request->getQueryParam('team'),
            'benutzer' => (string) $request->getQueryParam('benutzer'),
            'gliederung' => (string) $request->getQueryParam('gliederung'),
        ]));
    }
}
