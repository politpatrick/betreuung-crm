<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\EntryPoints;

use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\EntryPoint\EntryPoint;
use Espo\Core\EntryPoint\Traits\NoAuth;
use Espo\Modules\Betreuung\Tools\Anmeldung\AppRueckkehr;

/**
 * oauth-callback.php – ersetzt den Entry Point des Kerns (Eintrag in app/entryPoints.json des Moduls).
 * Rücksprünge der Mac-App gehen an betreuung:// (ADR 0022); alle anderen bekommen wie im Kern nur einen Hinweistext,
 * denn das Anmeldefenster im Browser liest Code und state selbst aus der Adresse.
 */
class OauthCallback implements EntryPoint
{
    use NoAuth;

    public function run(Request $request, Response $response): void
    {
        $ziel = AppRueckkehr::ziel($request->getQueryParams());

        if ($ziel !== null) {
            $response
                ->setStatus(302)
                ->setHeader('Location', $ziel)
                ->setHeader('Cache-Control', 'no-store');

            return;
        }

        $response->writeBody(<<<EOF
            If this window is not closed automatically, it can be because the used URL
            doesn't match the URL specified at Administration > Settings > Site URL.
            EOF);
    }
}
