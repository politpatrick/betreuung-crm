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
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Utils\Config;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Kalender\KalenderAbo as Werkzeug;
use Espo\ORM\EntityManager;

/**
 * GET Betreuung/kalenderAbo – Stand des eigenen Abos; POST {aktion: neu|aus|anzeige, anzeige} – Link erzeugen (nur dann
 * steht er in der Antwort), Abo beenden, Anzeige der Person ändern.
 */
class KalenderAbo implements Action
{
    public function __construct(
        private Werkzeug $werkzeug,
        private User $user,
        private EntityManager $entityManager,
        private Config $config,
    ) {}

    public function process(Request $request): Response
    {
        $antwort = [];

        if ($request->getMethod() === 'POST') {
            $d = $request->getParsedBody();

            match ($d->aktion ?? null) {
                'neu' => $antwort['link'] = rtrim((string) $this->config->get('siteUrl'), '/')
                    . '/?entryPoint=betreuungKalender&t=' . $this->werkzeug->neu($this->user),
                'aus' => $this->werkzeug->aus($this->user),
                'anzeige' => $this->werkzeug->anzeige($this->user, (string) ($d->anzeige ?? '')),
                default => throw new BadRequest(),
            };
        }

        $u = $this->entityManager->getEntityById('User', $this->user->getId());

        return ResponseComposer::json($antwort + ['aktiv' => (bool) $u->get('betreuungKalenderHash'),
            'anzeige' => Werkzeug::anzeigeVon($u)]);
    }
}
