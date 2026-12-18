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
 * POST Betreuung/archiv/hochladen {name, inhalt (Base64), person?, titel?} – Datei an paperless; sie erscheint nach
 * der Verarbeitung im Posteingang.
 */
class PostArchivHochladen implements Action
{
    public function __construct(private Archiv $archiv) {}

    public function process(Request $request): Response
    {
        $b = $request->getParsedBody();

        return ResponseComposer::json($this->archiv->hochladen((string) ($b->name ?? ''), (string) ($b->inhalt ?? ''),
            (string) ($b->person ?? ''), (string) ($b->titel ?? '')));
    }
}
