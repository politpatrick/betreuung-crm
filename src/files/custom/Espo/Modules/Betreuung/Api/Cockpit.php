<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Api;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Acl;
use Espo\Core\Api\Action;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Api\ResponseComposer;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Utils\Config;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Cockpit\Cockpit as Werkzeug;

/**
 * GET Betreuung/cockpit?umfang=mein|team|alle[&teil=…] – Fristen-Cockpit (Plan 5) für den angemeldeten Benutzer; mit teil
 * nur dieser Teil (ein Panel).
 */
class Cockpit implements Action
{
    public function __construct(
        private Werkzeug $cockpit,
        private User $user,
        private Acl $acl,
        private Config $config,
    ) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('Task', Acl\Table::ACTION_READ) || !$this->acl->checkScope('Betreuter', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        $umfang = in_array($request->getQueryParam('umfang'), ['mein', 'team', 'alle'], true) ? $request->getQueryParam('umfang') : 'mein';
        $heute = (new DateTimeImmutable('now', new DateTimeZone($this->config->get('timeZone') ?: 'Europe/Berlin')))->format('Y-m-d');

        $teil = $request->getQueryParam('teil');
        $teile = in_array($teil, ['ueberfaellig', 'bald', 'termine', 'berichte', 'ohneKontakt', 'emails'], true) ? [$teil] : null;

        return ResponseComposer::json($this->cockpit->daten($this->user, $umfang, $heute, $teile));
    }
}
