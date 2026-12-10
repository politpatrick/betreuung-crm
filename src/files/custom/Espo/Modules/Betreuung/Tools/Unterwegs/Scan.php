<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Unterwegs;

use Espo\Core\Exceptions\BadRequest;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Paperless\TagSync;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Dokumentenscan aus Unterwegs (Plan 27): Die im Browser entzerrten Seiten (OpenCV.js) werden ein PDF und gehen in den
 * paperless-Posteingang mit dem Tag der Person – paperless erkennt den Text, der Posteingang schlägt Absender, Datum und
 * Frist vor. Ohne paperless-Verbindung landet das PDF als Dokument in der Akte, damit nichts verloren geht.
 */
class Scan
{
    private const SEITEN = 30;
    private const SEITE_HOECHSTENS = 15 * 1024 * 1024;

    public function __construct(
        private EntityManager $entityManager,
        private Client $client,
        private TagSync $tagSync,
        private User $user,
    ) {}

    /**
     * @param list<string> $seiten JPEG je Seite, Base64
     * @return array{ziel: string, dokumentId?: string}
     * @throws BadRequest
     */
    public function ablegen(Entity $person, array $seiten, string $titel): array
    {
        if (count($seiten) > self::SEITEN) {
            throw new BadRequest('Höchstens ' . self::SEITEN . ' Seiten je Scan.');
        }

        $jpegs = array_map(function ($s) {
            $j = base64_decode((string) $s, true);

            return $j !== false && strlen($j) <= self::SEITE_HOECHSTENS ? $j : throw new BadRequest('Eine Seite ist beschädigt oder zu groß.');
        }, array_values($seiten));
        $pdf = ScanPdf::aus($jpegs);
        $name = mb_substr((trim($titel) ?: 'Scan') . ' – ' . date('d.m.Y'), 0, 120);
        $datei = trim((string) preg_replace('/[^\pL\pN._ -]+/u', '-', $name), ' -') . '.pdf';

        if ($this->client->isEnabled()) {
            $tag = (int) ($person->get('paperlessTagId') ?: $this->tagSync->sync($person));
            $this->client->upload('documents/post_document/', $datei, $pdf,
                array_filter(['title' => $name, 'created' => date('Y-m-d'), 'tags' => $tag ? [$tag] : null], fn ($v) => $v !== null));

            return ['ziel' => 'paperless'];
        }

        $att = $this->entityManager->createEntity('Attachment', ['name' => $datei, 'type' => 'application/pdf', 'role' => 'Attachment',
            'relatedType' => 'Document', 'field' => 'file', 'contents' => $pdf]);
        $doc = $this->entityManager->createEntity('Document', ['name' => $name, 'fileId' => $att->getId(), 'status' => 'Active',
            'richtung' => 'Eingang', 'dokumentDatum' => date('Y-m-d'), 'betreuteIds' => [$person->getId()],
            'assignedUserId' => $this->user->getId(), 'teamsIds' => $person->getLinkMultipleIdList('teams')]);
        $this->entityManager->saveEntity($att->set('relatedId', $doc->getId()));

        return ['ziel' => 'akte', 'dokumentId' => $doc->getId()];
    }
}
