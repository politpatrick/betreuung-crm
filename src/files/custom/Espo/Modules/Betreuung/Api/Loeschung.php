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
use Espo\Core\Exceptions\Forbidden;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Loeschung\Loeschung as Tool;

/**
 * Akte zur Löschung freigeben (Plan 14b), nur Admins:
 * GET  Betreuung/person/:id/loeschung – was gelöscht würde
 * POST Betreuung/person/:id/loeschung – endgültig löschen, → {protokollId}
 */
class Loeschung implements Action
{
    public function __construct(
        private Tool $loeschung,
        private User $user,
    ) {}

    public function process(Request $request): Response
    {
        if (!$this->user->isAdmin()) {
            throw new Forbidden();
        }

        $id = (string) $request->getRouteParam('id');

        return ResponseComposer::json($request->getMethod() === 'POST'
            ? ['protokollId' => $this->loeschung->loeschen($id)]
            : $this->loeschung->umfang($id));
    }
}
