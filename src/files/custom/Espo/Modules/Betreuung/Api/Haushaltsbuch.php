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
use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Buchungen;
use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Quittung;
use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Rechnungslegung;
use Espo\ORM\EntityManager;

/**
 * Haushaltsbuch (Plan 2c.14), je nach Route:
 * GET  Betreuung/vermoegen/:id/buchungen?von&bis – Buchungen und Bestand eines Kontos bzw. der Kasse
 * POST Betreuung/vermoegen/:id/import {datei: Base64, zuordnung} – Kontoauszug einlesen
 * POST Betreuung/vermoegen/:id/kasse {datum, betrag, zweck, gegenseite, kategorie, belegId} – Kassenbuchung
 * GET  Betreuung/person/:id/haushaltsbuch?von&bis – Übersicht (wie Rechnungslegung)
 * POST Betreuung/buchung/:id/quittung – Quittung als PDF-Dokument
 */
class Haushaltsbuch implements Action
{
    public function __construct(
        private Buchungen $buchungen,
        private Rechnungslegung $rechnungslegung,
        private Quittung $quittung,
        private EntityManager $entityManager,
        private Acl $acl,
    ) {}

    public function process(Request $request): Response
    {
        $id = (string) $request->getRouteParam('id');
        $pfad = $request->getResourcePath();
        $d = $request->getMethod() === 'POST' ? $request->getParsedBody() : null;
        $datum = function (string $name, string $standard) use ($request) {
            $w = (string) $request->getQueryParam($name);

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $w) ? $w : $standard;
        };
        $von = $datum('von', date('Y') . '-01-01');
        $bis = $datum('bis', date('Y-m-d'));

        return ResponseComposer::json(match (true) {
            str_ends_with($pfad, '/import') => $this->buchungen->import($id,
                base64_decode((string) ($d->datei ?? ''), true) ?: throw new BadRequest('Keine Datei.'), (array) ($d->zuordnung ?? [])),
            str_ends_with($pfad, '/kasse') => ['id' => $this->buchungen->kasse($id, $d)],
            str_ends_with($pfad, '/quittung') => (fn ($doc) => ['id' => $doc->getId(), 'fileId' => $doc->get('fileId')])($this->quittung->erstellen($id)),
            str_ends_with($pfad, '/haushaltsbuch') => $this->uebersicht($id, $von, $bis),
            default => $this->buchungen->liste($id, $von, $bis),
        });
    }

    /** @return array<string, mixed> */
    private function uebersicht(string $personId, string $von, string $bis): array
    {
        $p = $this->entityManager->getEntityById('Betreuter', $personId) ?? throw new NotFound();

        if (!$this->acl->checkEntityRead($p) || !$this->acl->checkScope('BetreuungBuchung', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        return $this->rechnungslegung->daten($personId, $von, $bis);
    }
}
