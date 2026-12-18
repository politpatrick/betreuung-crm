<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Api;

use Espo\Core\Api\Action;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Api\ResponseComposer;
use Espo\Modules\Betreuung\Tools\Archiv\Archiv;

/**
 * GET Betreuung/archiv?q=…&person=…&ohnePerson=1&korrespondent=…&typ=…&tags=1,2&von=…&bis=…&sortierung=…&aehnlich=…&seite=…
 * – Suche im Archiv (paperless) mit den Rechten des CRM.
 */
class GetArchiv implements Action
{
    public function __construct(private Archiv $archiv) {}

    public function process(Request $request): Response
    {
        $p = fn (string $n) => $request->getQueryParam($n);

        return ResponseComposer::json($this->archiv->suche([
            'q' => (string) $p('q'), 'person' => (string) $p('person'), 'ohnePerson' => (bool) $p('ohnePerson'),
            'korrespondent' => (int) $p('korrespondent'), 'typ' => (int) $p('typ'),
            'tags' => array_filter(array_map('intval', explode(',', (string) $p('tags')))),
            'von' => (string) $p('von'), 'bis' => (string) $p('bis'), 'sortierung' => (string) $p('sortierung'),
            'aehnlich' => (int) $p('aehnlich'), 'seite' => (int) $p('seite'),
        ]));
    }
}
