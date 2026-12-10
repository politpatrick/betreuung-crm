<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Posteingang;

use Espo\Core\Acl;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Paperless\Kennzeichen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Schriftstücke in paperless: die einer betreuten Person (ihr Tag) bzw. eines Vorgangs (Feld „EspoCRM-Vorgang“),
 * seitenweise mit Suche; Zugriffsprüfung für die Vorschau.
 */
class Schriftstuecke
{
    public function __construct(
        private Client $client,
        private EntityManager $entityManager,
        private Acl $acl,
        private Zugriff $zugriff,
        private Kennzeichen $kennzeichen,
    ) {}

    /**
     * Schriftstücke einer betreuten Person (paperless-Dokumente mit ihrem Tag).
     *
     * @throws Forbidden
     * @throws NotFound
     * @throws Error
     */
    public function getPersonDocuments(string $betreuterId, string $search, int $page): stdClass
    {
        $betreuter = $this->getReadable('Betreuter', $betreuterId);

        if (!$this->client->isEnabled()) {
            return (object) ['enabled' => false, 'list' => [], 'total' => 0];
        }

        $tagId = $betreuter->get('paperlessTagId');

        if (!$tagId) {
            return (object) ['enabled' => true, 'noTag' => true, 'list' => [], 'total' => 0];
        }

        return $this->listDocuments(['tags__id__all' => $tagId], $search, $page);
    }

    /**
     * Schriftstücke eines Vorgangs (paperless-Feld „EspoCRM-Vorgang“).
     *
     * @throws Forbidden
     * @throws NotFound
     * @throws Error
     */
    public function getCaseDocuments(string $caseId, string $search, int $page): stdClass
    {
        $case = $this->getReadable('Case', $caseId);

        if (!$this->client->isEnabled()) {
            return (object) ['enabled' => false, 'list' => [], 'total' => 0];
        }

        $fieldId = $this->kennzeichen->vorgangFeldId(false);

        if (!$fieldId) {
            return (object) ['enabled' => true, 'list' => [], 'total' => 0]; // noch nie etwas zugeordnet
        }

        $query = json_encode([$fieldId, 'exact', $case->getId()]);

        return $this->listDocuments(['custom_field_query' => $query], $search, $page);
    }

    /**
     * For the preview: allowed if the document belongs to a person the user may read,
     * or lies unassigned in the Posteingang and the user may use the Posteingang.
     *
     * @throws Forbidden
     * @throws Error
     */
    public function assertDocumentAccess(int $id): void
    {
        $doc = $this->client->json('GET', "documents/$id/", ['fields' => 'id,tags']);

        $this->zugriff->dokumentPruefen($doc['tags'] ?? []);
    }

    /**
     * @throws Forbidden
     * @throws NotFound
     */
    private function getReadable(string $entityType, string $id): Entity
    {
        $entity = $this->entityManager->getEntityById($entityType, $id);

        if (!$entity) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($entity)) {
            throw new Forbidden();
        }

        return $entity;
    }

    /**
     * @param array<string, scalar> $filter
     * @throws Error
     */
    private function listDocuments(array $filter, string $search, int $page): stdClass
    {
        $pageSize = 20;
        $query = $filter + [
            'ordering' => '-created',
            'page_size' => $pageSize,
            'page' => max(1, $page),
            'fields' => Kennzeichen::LISTENFELDER,
        ];

        $search = trim($search);

        if ($search !== '') {
            $query['text'] = mb_substr($search, 0, 200);
        }

        try {
            $data = $this->client->json('GET', 'documents/', $query);
        } catch (Error $e) {
            if ($page > 1 && str_contains($e->getMessage(), 'nicht gefunden')) {
                $data = ['count' => 0, 'results' => []]; // page beyond the end
            } else {
                throw $e;
            }
        }

        $correspondents = array_column($this->client->all('correspondents/'), 'name', 'id');
        $documentTypes = array_column($this->client->all('document_types/'), 'name', 'id');
        $inboxTagIds = $this->kennzeichen->inboxTagIds();

        $list = array_map(fn (array $d) => [
            'id' => $d['id'],
            'title' => $d['title'],
            'created' => $d['created'],
            'pageCount' => $d['page_count'] ?? null,
            'correspondent' => $correspondents[$d['correspondent'] ?? 0] ?? null,
            'documentType' => $documentTypes[$d['document_type'] ?? 0] ?? null,
            'inInbox' => (bool) array_intersect($d['tags'] ?? [], $inboxTagIds),
        ], $data['results'] ?? []);

        return (object) [
            'enabled' => true,
            'total' => $data['count'] ?? count($list),
            'page' => max(1, $page),
            'pageSize' => $pageSize,
            'list' => $list,
            'paperlessUrl' => $this->client->getPublicUrl(),
        ];
    }
}
