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
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Akte\Aktenpaket;
use Espo\ORM\EntityManager;
use GuzzleHttp\Psr7\Stream;

/**
 * ?entryPoint=betreuungAktenpaket&id=…&dokumente=1 – Übergabepaket (ZIP) der Akte herunterladen (angemeldet,
 * Bearbeitungsrecht an der Person). Der Abruf wird im Verlauf der Person vermerkt (Datenschutz-Nachweis).
 */
class BetreuungAktenpaket implements EntryPoint
{
    public function __construct(
        private Aktenpaket $paket,
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
    ) {}

    public function run(Request $request, Response $response): void
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $request->getQueryParam('id')) ?? throw new NotFound();

        if (!$this->acl->checkEntityEdit($person)) {
            throw new Forbidden('Das Übergabepaket braucht das Recht, die Akte zu bearbeiten.');
        }

        $mitDokumenten = $request->getQueryParam('dokumente') === '1';
        $pfad = $this->paket->zip($person, $mitDokumenten);
        register_shutdown_function(fn () => @unlink($pfad));

        $this->entityManager->createEntity('Note', ['type' => 'Post', 'parentType' => 'Betreuter', 'parentId' => $person->getId(),
            'post' => 'Übergabepaket der Akte heruntergeladen (' . ($mitDokumenten ? 'mit' : 'ohne') . ' Dokumentdateien) von ' . $this->user->get('name') . '.']);

        $name = 'Akte_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) iconv('UTF-8', 'ASCII//TRANSLIT', (string) $person->get('lastName')))
            . '_' . $person->get('aktennummer') . '_' . date('Y-m-d') . '.zip';

        $response
            ->setHeader('Content-Type', 'application/zip')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setHeader('Content-Length', (string) filesize($pfad))
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(new Stream(fopen($pfad, 'rb')));
    }
}
