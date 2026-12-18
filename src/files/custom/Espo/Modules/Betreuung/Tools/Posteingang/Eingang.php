<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Posteingang;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Fristen\FristRechner;
use Espo\Modules\Betreuung\Tools\Fristen\WebhookService;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Paperless\Kennzeichen;
use Espo\Modules\Betreuung\Tools\Paperless\KorrespondentSync;
use Espo\Modules\Betreuung\Tools\Paperless\TagSync;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Posteingang: neue Dokumente in paperless (Posteingangs-Tag, nicht von EspoCRM abgelegt) der Reihe nach – Liste,
 * ein Dokument mit Vorschlägen (Person, Absender, Datum, Fristen), Zuordnen zu Person, Vorgang und Frist.
 */
class Eingang
{
    public function __construct(
        private Client $client,
        private TagSync $tagSync,
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
        private WebhookService $webhookService,
        private FristRechner $fristRechner,
        private DokumentDatum $dokumentDatum,
        private KorrespondentSync $korrespondenten,
        private VorgangVorschlag $vorschlag,
        private AbsenderErkennung $absenderErkennung,
        private Zugriff $zugriff,
        private Kennzeichen $kennzeichen,
    ) {}

    /**
     * @throws Forbidden
     * @throws Error
     */
    public function getList(): stdClass
    {
        $this->zugriff->pruefen();

        $ablage = $this->client->tagId(Kennzeichen::ABLAGE_TAG);
        $data = $this->client->json('GET', 'documents/', array_filter([
            'tags__id__none' => $ablage,
            'is_in_inbox' => 'true',
            'ordering' => 'added',
            'page_size' => 100,
            'fields' => Kennzeichen::LISTENFELDER,
        ]));

        $list = $data['results'] ?? [];
        $allTagIds = array_merge([], ...array_map(fn ($d) => $d['tags'] ?? [], $list));
        $personMap = $this->zugriff->personen($allTagIds);
        $anyPersonMap = $this->zugriff->personen($allTagIds, false);

        // Hide inbox documents already tagged for persons this user may not see.
        $list = array_values(array_filter($list, function ($doc) use ($personMap, $anyPersonMap) {
            $tags = $doc['tags'] ?? [];

            return array_intersect_key($personMap, array_flip($tags))
                || !array_intersect_key($anyPersonMap, array_flip($tags));
        }));

        $fristen = $this->getAutoFristen(array_column($list, 'id'));

        foreach ($list as &$doc) {
            $doc['betreute'] = $this->zugriff->auswahl($doc['tags'] ?? [], $personMap);
            $doc['frist'] = $fristen[$doc['id']] ?? null;
        }

        return (object) [
            'total' => count($list),
            'list' => $list,
            'paperlessUrl' => $this->client->getPublicUrl(),
        ];
    }

    /**
     * @throws Forbidden
     * @throws Error
     */
    public function getDocument(int $id): stdClass
    {
        $this->zugriff->pruefen();

        $doc = $this->client->json('GET', "documents/$id/", [
            'fields' => Kennzeichen::LISTENFELDER . ',content',
        ]);
        $this->zugriff->dokumentPruefen($doc['tags'] ?? []);
        $suggestions = $this->client->json('GET', "documents/$id/suggestions/");

        $tagIds = array_unique(array_merge($doc['tags'] ?? [], $suggestions['tags'] ?? []));
        $persons = $this->zugriff->auswahl($tagIds, $this->zugriff->personen($tagIds));

        $content = trim(preg_replace('/\s+/u', ' ', (string) ($doc['content'] ?? '')));
        unset($doc['content']);

        $erkannt = $this->dokumentDatum->find($content);
        $persons = $this->nachAktenzeichen($persons, $content);

        // Absender aus dem Briefkopf (zuerst unter Institutionen/Kontakten der Person), sonst paperless
        $person = count($persons) === 1 ? $this->entityManager->getEntityById('Betreuter', $persons[0]['id']) : null;
        $ausText = $this->absenderErkennung->erkennen($content, $person);
        $vonPaperless = $this->korrespondenten->eintragFuer($doc['correspondent'] ?? ($suggestions['correspondents'][0] ?? null));
        $paperlessDatum = !empty($doc['created']) ? substr((string) $doc['created'], 0, 10) : null;

        return (object) [
            'document' => $doc,
            'excerpt' => mb_substr($content, 0, 600),
            'betreute' => $persons,
            'correspondentId' => $this->wert($ausText ?? $vonPaperless),
            'absenderQuelle' => $ausText ? 'text' : ($vonPaperless ? 'paperless' : null),
            'documentTypeId' => $doc['document_type'] ?? ($suggestions['document_types'][0] ?? null),
            'dates' => $suggestions['dates'] ?? [],
            'dokumentDatum' => $erkannt ?? $paperlessDatum,
            'datumErkannt' => $erkannt !== null,
            // Gleiche Berechnung wie beim automatischen Webhook (§ 37 SGB X, §§ 84, 64 SGG).
            'fristVorschlaege' => array_map(
                fn (string $d) => ['datum' => $d] + $this->fristRechner->widerspruchsfrist($d),
                array_values(array_unique(array_filter(array_merge(
                    [$erkannt],
                    $suggestions['dates'] ?? [],
                    [$paperlessDatum]
                ))))
            ),
            'autoFrist' => $this->autoFristData($id),
            'paperlessUrl' => $this->client->getPublicUrl(),
        ];
    }

    /**
     * Assign one inbox document to a betreute Person; optionally create a Vorgang and a Frist.
     *
     * @throws BadRequest
     * @throws Forbidden
     * @throws NotFound
     * @throws Error
     */
    public function assign(int $id, stdClass $data): stdClass
    {
        $this->zugriff->pruefen();

        $betreuter = $this->entityManager->getEntityById('Betreuter', (string) ($data->betreuterId ?? ''));

        if (!$betreuter) {
            throw new BadRequest('Bitte eine betreute Person auswählen.');
        }

        if (!$this->acl->checkEntityRead($betreuter)) {
            throw new Forbidden('Kein Zugriff auf diese betreute Person.');
        }

        $vorgang = $data->vorgang ?? (object) ['mode' => 'none'];
        $task = $data->task ?? null;
        $absender = $this->beteiligter((string) ($data->correspondentId ?? ''));

        if (!$absender) {
            throw new BadRequest('Bitte einen Absender aus dem Adressbuch wählen.');
        }

        // an mich, an die betreute Person oder an einen Eintrag des Adressbuchs („Typ:id“)
        $empfaenger = match ($data->empfaenger ?? 'ich') {
            'ich' => $this->user,
            'betreuter' => $betreuter,
            default => $this->beteiligter((string) $data->empfaenger) ?? $this->user,
        };
        $ansprechpartner = !empty($data->ansprechpartnerId)
            ? $this->entityManager->getEntityById('Contact', (string) $data->ansprechpartnerId) : null;

        if ($ansprechpartner && !$this->acl->checkEntityRead($ansprechpartner)) {
            $ansprechpartner = null;
        }

        if (($vorgang->mode ?? 'none') === 'new' && !$this->acl->checkScope('Case', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, Vorgänge anzulegen.');
        }

        if (!empty($task->enabled) && !$this->acl->checkScope('Task', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, Aufgaben anzulegen.');
        }

        // 1. paperless: person tag on, inbox tags off, metadata.
        $personTagId = $betreuter->get('paperlessTagId') ?: $this->tagSync->sync($betreuter);

        if (!$personTagId) {
            throw new Error('paperless-Tag der Person konnte nicht angelegt werden.');
        }

        $doc = $this->client->json('GET', "documents/$id/", ['fields' => 'id,title,tags,custom_fields']);
        $this->zugriff->dokumentPruefen($doc['tags'] ?? []);
        $inboxTagIds = $this->kennzeichen->inboxTagIds();

        $tags = array_values(array_unique(array_merge(
            array_diff($doc['tags'] ?? [], $inboxTagIds),
            [(int) $personTagId]
        )));

        $patch = ['tags' => $tags];
        $title = trim((string) ($data->title ?? ''));

        if ($title !== '') {
            $patch['title'] = mb_substr($title, 0, 128);
        }

        $patch['correspondent'] = $absender->get('paperlessKorrespondentId') ?: $this->korrespondenten->sync($absender);

        if (property_exists($data, 'documentTypeId')) {
            $patch['document_type'] = $data->documentTypeId ? (int) $data->documentTypeId : null;
        }

        if (!empty($data->created)) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data->created)) {
                throw new BadRequest('Bitte ein gültiges Dokumentdatum angeben.');
            }

            $patch['created'] = $data->created;
        }

        $this->client->json('PATCH', "documents/$id/", [], $patch);

        $title = $patch['title'] ?? $doc['title'];
        // Link ins Archiv des CRM statt in die Oberfläche von paperless (ADR 0024)
        $docUrl = \Espo\Modules\Betreuung\Tools\Archiv\Archiv::adresse((string) $this->webhookService->siteUrl(), (int) $id);
        $teamsIds = $betreuter->getLinkMultipleIdList('teams');
        $result = (object) ['caseId' => null, 'taskId' => null];

        // 2. EspoCRM: Vorgang (optional).
        $case = null;

        if (($vorgang->mode ?? 'none') === 'new') {
            $name = trim((string) ($vorgang->name ?? '')) ?: $title;
            $case = $this->entityManager->createEntity('Case', [
                'name' => mb_substr($name, 0, 255),
                'vorgangsart' => $vorgang->vorgangsart ?? null,
                'status' => 'Offen',
                'betreuterId' => $betreuter->getId(),
                'assignedUserId' => $this->user->getId(),
                'teamsIds' => $teamsIds,
                'description' => "Schriftstück: $title\n$docUrl",
                // Absender am Vorgang (Organisation bzw. Privatperson): Grundlage für spätere Vorgangsvorschläge
                'accountId' => $absender->getEntityType() === 'Account' ? $absender->getId() : null,
                'contactsIds' => $absender->getEntityType() === 'Contact' ? [$absender->getId()] : [],
            ]);
        } elseif (($vorgang->mode ?? 'none') === 'existing' && !empty($vorgang->id)) {
            $case = $this->entityManager->getEntityById('Case', (string) $vorgang->id);

            if (!$case || !$this->acl->checkEntityRead($case)) {
                throw new Forbidden('Kein Zugriff auf diesen Vorgang.');
            }

            if ($case->get('betreuterId') !== $betreuter->getId()) {
                throw new BadRequest('Der Vorgang gehört nicht zu dieser betreuten Person.');
            }
        }

        $result->caseId = $case?->getId();

        if ($case) {
            // Schriftstück am Vorgang ablegen (Panel „Schriftstücke“ am Vorgang).
            $fieldId = $this->kennzeichen->vorgangFeldId();
            $customFields = array_values(array_filter(
                $doc['custom_fields'] ?? [],
                fn ($cf) => (int) $cf['field'] !== $fieldId
            ));
            $customFields[] = ['field' => $fieldId, 'value' => $case->getId()];

            $this->client->json('PATCH', "documents/$id/", [], ['custom_fields' => $customFields]);
        }

        // 3. EspoCRM: Frist als Aufgabe (optional). Eine beim Einlesen automatisch
        //    angelegte Frist wird übernommen statt doppelt angelegt.
        $autoTask = $this->getOpenAutoTask($id);

        if (!empty($task->enabled)) {
            $date = (string) ($task->date ?? '');

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new BadRequest('Bitte ein gültiges Fristdatum angeben.');
            }

            $values = [
                'name' => mb_substr(trim((string) ($task->name ?? '')) ?: "Frist: $title", 0, 255),
                'dateEndDate' => $date,
                'fristart' => $task->fristart ?? null,
                'parentType' => $case ? 'Case' : 'Betreuter',
                'parentId' => $case ? $case->getId() : $betreuter->getId(),
                'assignedUserId' => $this->user->getId(),
                'teamsIds' => $teamsIds,
            ];

            if ($autoTask) {
                if ($autoTask->get('dateStartDate') && $autoTask->get('dateStartDate') > $date) {
                    $values['dateStartDate'] = $date; // Vorfrist darf nicht nach dem Fristende liegen
                }

                $autoTask->set($values + [
                    'description' => $autoTask->get('description') . "\n\nIm Posteingang geprüft von "
                        . $this->user->get('name') . ' am ' . date('d.m.Y') . '.',
                ]);
                $this->entityManager->saveEntity($autoTask);
                $result->taskId = $autoTask->getId();
            } else {
                $taskEntity = $this->entityManager->createEntity('Task', $values + [
                    'status' => 'Not Started',
                    'paperlessDokumentId' => $id,
                    'description' => "Schriftstück: $title\n$docUrl",
                ]);

                $result->taskId = $taskEntity->getId();
            }
        } elseif ($autoTask) {
            // Bewusst „keine Frist“ gewählt: automatische Frist nachvollziehbar abbrechen.
            $autoTask->set([
                'status' => 'Canceled',
                'parentType' => 'Betreuter',
                'parentId' => $betreuter->getId(),
                'teamsIds' => $teamsIds,
                'description' => $autoTask->get('description') . "\n\nIm Posteingang als nicht fristrelevant "
                    . 'markiert von ' . $this->user->get('name') . ' am ' . date('d.m.Y') . '.',
            ]);
            $this->entityManager->saveEntity($autoTask);
            $result->canceledTaskId = $autoTask->getId();
        }

        // 4. Verlauf der Person.
        $post = "Schriftstück zugeordnet: **$title**\n$docUrl";

        if ($case) {
            $post .= "\nVorgang: " . $case->get('name');
        }

        if (!empty($task->enabled)) {
            $post .= "\nFrist: " . date('d.m.Y', strtotime((string) $task->date));
        } elseif ($autoTask) {
            $post .= "\nAutomatisch berechnete Widerspruchsfrist verworfen (nicht fristrelevant).";
        }

        $this->entityManager->createEntity('Note', [
            'type' => 'Post',
            'parentType' => 'Betreuter',
            'parentId' => $betreuter->getId(),
            'post' => $post,
            'createdById' => $this->user->getId(),
        ]);

        if ($case) {
            $this->entityManager->createEntity('Note', [
                'type' => 'Post',
                'parentType' => 'Case',
                'parentId' => $case->getId(),
                'post' => "Schriftstück zugeordnet: **$title**\n$docUrl",
                'createdById' => $this->user->getId(),
            ]);
        }

        // 5. Dokument in EspoCRM (Datei bleibt in paperless).
        $dokument = $this->entityManager->getRDBRepository('Document')->where(['paperlessId' => $id])->findOne()
            ?? $this->entityManager->getNewEntity('Document');
        $typId = array_key_exists('document_type', $patch) ? $patch['document_type'] : null;
        $typ = $typId ? ($this->client->json('GET', "document_types/$typId/", ['fields' => 'id,name'])['name'] ?? null) : null;
        $dokument->set([
            'name' => $title,
            'status' => 'Active',
            'paperlessId' => $id,
            'betreuteIds' => [$betreuter->getId()],
            'vorgangId' => $case?->getId(),
            'richtung' => 'Eingang',
            'absenderType' => $absender->getEntityType(),
            'absenderId' => $absender->getId(),
            'empfaengerType' => $empfaenger->getEntityType(),
            'empfaengerId' => $empfaenger->getId(),
            'ansprechpartnerId' => $ansprechpartner?->getId(),
            'dokumentDatum' => $patch['created'] ?? null,
            'dokumenttyp' => $typ,
            'assignedUserId' => $this->user->getId(),
            'teamsIds' => $teamsIds,
            'description' => $docUrl,
        ]);
        // Typ steht schon in paperless (Patch oben) – nicht zurückschreiben
        $this->entityManager->saveEntity($dokument, [\Espo\Modules\Betreuung\Tools\Paperless\DokumenttypAbgleich::OPTION => true]);
        $result->documentId = $dokument->getId();

        return $result;
    }

    /**
     * Vorgangsvorschlag für ein Schreiben (siehe VorgangVorschlag), nur lesbare Vorgänge.
     *
     * @return ?array{id: string, name: string, grund: string}
     * @throws Forbidden
     */
    public function vorgangVorschlag(string $betreuterId, string $absender, ?string $ansprechpartnerId): ?array
    {
        $this->zugriff->pruefen();

        $person = $this->entityManager->getEntityById('Betreuter', $betreuterId);
        $abs = $this->beteiligter($absender);

        if (!$person || !$this->acl->checkEntityRead($person) || !$abs) {
            return null;
        }

        $t = $this->vorschlag->vorschlag($person, $abs, $ansprechpartnerId);

        return $t && $this->acl->checkEntityRead($t['case'])
            ? ['id' => $t['case']->getId(), 'name' => (string) $t['case']->get('name'), 'grund' => $t['grund']] : null;
    }

    /**
     * „Typ:id“ aus dem Formular → lesbarer Eintrag des Adressbuchs.
     */
    private function beteiligter(string $wert): ?Entity
    {
        [$typ, $id] = array_pad(explode(':', $wert, 2), 2, '');

        if (!in_array($typ, KorrespondentSync::TYPEN, true) || $id === '') {
            return null;
        }

        $e = $this->entityManager->getEntityById($typ, $id);

        return $e && $this->acl->checkEntityRead($e) ? $e : null;
    }

    private function wert(?Entity $e): ?string
    {
        return $e ? $e->getEntityType() . ':' . $e->getId() : null;
    }

    private function getOpenAutoTask(int $docId): ?Entity
    {
        $task = $this->webhookService->findTask($docId);

        return $task && !in_array($task->get('status'), ['Completed', 'Canceled'], true) ? $task : null;
    }

    /**
     * @return ?array{id: string, name: string, dateEndDate: ?string, dateStartDate: ?string, fristart: ?string}
     */
    private function autoFristData(int $docId): ?array
    {
        $task = $this->getOpenAutoTask($docId);

        return $task ? [
            'id' => $task->getId(),
            'name' => $task->get('name'),
            'dateEndDate' => $task->get('dateEndDate'),
            'dateStartDate' => $task->get('dateStartDate'),
            'fristart' => $task->get('fristart'),
        ] : null;
    }

    /**
     * @param int[] $docIds
     * @return array<int, string> docId → Fristende
     */
    private function getAutoFristen(array $docIds): array
    {
        if (!$docIds) {
            return [];
        }

        $map = [];
        $tasks = $this->entityManager->getRDBRepository('Task')
            ->where([
                'paperlessDokumentId' => $docIds,
                'fristart' => WebhookService::FRISTART,
                'status!=' => ['Completed', 'Canceled'],
            ])
            ->find();

        foreach ($tasks as $t) {
            $map[(int) $t->get('paperlessDokumentId')] = $t->get('dateEndDate');
        }

        return $map;
    }

    /**
     * Mehrere Personen erkannt (z. B. gleicher Name): steht ein Aktenzeichen im Text, nur diese Person(en).
     *
     * @param list<array{id: string, name: mixed, aktenzeichen: mixed}> $persons
     * @return list<array{id: string, name: mixed, aktenzeichen: mixed}>
     */
    private function nachAktenzeichen(array $persons, string $text): array
    {
        if (count($persons) < 2) {
            return $persons;
        }

        $treffer = array_values(array_filter($persons, function (array $p) use ($text) {
            $az = trim((string) $p['aktenzeichen']);
            // Leerzeichen im Aktenzeichen tolerant („XVII 202/24“, „XVII202/24“)
            $muster = '/(?<![\p{L}\p{N}])' . preg_replace('/\\\\ |\s+/', '\s*', preg_quote($az, '/')) . '(?![\p{L}\p{N}])/iu';

            return $az !== '' && preg_match($muster, $text);
        }));

        return $treffer ?: $persons;
    }
}
