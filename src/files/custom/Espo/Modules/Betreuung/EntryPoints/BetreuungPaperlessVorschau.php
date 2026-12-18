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
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Posteingang\Schriftstuecke;

/**
 * Streams the PDF preview (or thumbnail) of a paperless document through EspoCRM,
 * so the browser never needs the paperless token.
 * ?entryPoint=betreuungPaperlessVorschau&id=123[&art=thumb|download][&version=456] – mit version eine frühere Fassung
 * (Archiv im CRM), mit art=download die Datei zum Speichern.
 */
class BetreuungPaperlessVorschau implements EntryPoint
{
    public function __construct(
        private Client $client,
        private Acl $acl,
        private Schriftstuecke $service,
    ) {}

    public function run(Request $request, Response $response): void
    {
        if (!$this->acl->checkScope('Betreuter', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        $id = (int) $request->getQueryParam('id');

        if ($id <= 0) {
            throw new BadRequest();
        }

        // Only documents of readable persons or unassigned Posteingang documents.
        $this->service->assertDocumentAccess($id);

        $art = in_array($request->getQueryParam('art'), ['thumb', 'download'], true) ? $request->getQueryParam('art') : 'preview';
        $version = (int) $request->getQueryParam('version');

        [$contentType, $body] = $this->client->binary("documents/$id/$art/", $version > 0 ? ['version' => $version] : []);

        $response
            ->setHeader('Content-Type', $contentType ?: 'application/pdf')
            ->setHeader('Content-Disposition', $art === 'download' ? 'attachment; filename="dokument-' . $id . ($version ? "-fassung-$version" : '')
                . '.pdf"' : 'inline')
            ->setHeader('Cache-Control', 'private, max-age=300')
            ->writeBody($body);
    }
}
