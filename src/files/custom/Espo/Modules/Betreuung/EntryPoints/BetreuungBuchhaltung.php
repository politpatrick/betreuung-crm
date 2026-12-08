<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\EntryPoints;

use Espo\Core\Acl;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\EntryPoint\EntryPoint;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Utils\Config;
use Espo\Modules\Betreuung\Tools\Verguetung\Buchhaltungsexport;

/**
 * ?entryPoint=betreuungBuchhaltung&art=uebersicht|buchungen&von=JJJJ-MM-TT&bis=JJJJ-MM-TT[&bezug=antrag|festsetzung|zahlung]
 * – CSV für die Buchhaltung herunterladen (Plan 2c.11).
 */
class BetreuungBuchhaltung implements EntryPoint
{
    public function __construct(
        private Buchhaltungsexport $export,
        private Acl $acl,
        private Config $config,
    ) {}

    public function run(Request $request, Response $response): void
    {
        if (!$this->acl->checkScope('BetreuungAbrechnung', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        $von = (string) $request->getQueryParam('von');
        $bis = (string) $request->getQueryParam('bis');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $von) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bis) || $von > $bis) {
            throw new BadRequest('Zeitraum im Format JJJJ-MM-TT angeben.');
        }

        $buchungen = $request->getQueryParam('art') === 'buchungen';
        $csv = $buchungen
            ? $this->export->buchungen($von, $bis, (array) $this->config->get('betreuungBuchhaltung'))
            : $this->export->uebersicht($von, $bis, (string) $request->getQueryParam('bezug'));

        $response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . ($buchungen ? 'Zahlungseingaenge' : 'Verguetungen')
                . "_{$von}_{$bis}.csv\"")
            ->setHeader('Cache-Control', 'no-store')
            ->writeBody($csv);
    }
}
