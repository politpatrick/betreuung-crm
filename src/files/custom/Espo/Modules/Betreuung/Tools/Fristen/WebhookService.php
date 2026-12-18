<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Fristen;

use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Utils\Config;
use Espo\Core\Utils\Log;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Widerspruchsfristen direkt beim Einlesen: ein paperless-Workflow ruft bei jedem neuen
 * Dokument mit Rechtsbehelfsbelehrung diesen Webhook auf. Der Webhook überträgt nur die
 * Dokumentnummer; alles Weitere holt EspoCRM selbst über die paperless-API.
 */
class WebhookService
{
    public const WORKFLOW_NAME = 'EspoCRM: Widerspruchsfristen';
    public const FRISTART = 'Widerspruchsfrist';
    public const HEADER = 'X-Betreuung-Secret';

    /** Erkennt Bescheide mit Rechtsbehelfsbelehrung (paperless wertet die Regel mit Python aus). */
    public const MATCH = 'Rechtsbehelfsbelehrung|Rechtsmittelbelehrung'
        . '|Widerspruch[\s\S]{0,150}(binnen|innerhalb)[\s\S]{0,40}Monat'
        . '|(binnen|innerhalb)[\s\S]{0,40}Monat[\s\S]{0,150}Widerspruch';

    private const TRIGGER_DOCUMENT_ADDED = 2;
    private const ACTION_WEBHOOK = 4;
    private const MATCH_REGEX = 4;

    public function __construct(
        private Client $client,
        private EntityManager $entityManager,
        private FristRechner $rechner,
        private Config $config,
        private Log $log,
        private \Espo\Modules\Betreuung\Tools\Paperless\KorrespondentSync $korrespondenten,
        private \Espo\Modules\Betreuung\Tools\Posteingang\VorgangVorschlag $vorschlag,
    ) {}

    /** Adresse des CRM (für Links in Aufgaben) */
    public function siteUrl(): string
    {
        return (string) $this->config->get('siteUrl');
    }

    /**
     * @throws Forbidden
     * @throws BadRequest
     * @throws Error
     */
    public function handle(?string $secret, stdClass $payload): stdClass
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');
        $expected = (string) ($integration?->get('webhookSecret') ?? '');

        if (!$integration || !$integration->get('enabled') || $expected === '' || !hash_equals($expected, (string) $secret)) {
            throw new Forbidden('Webhook nicht autorisiert.');
        }

        $docId = (int) ($payload->doc_id ?? 0);

        if ($docId <= 0) {
            throw new BadRequest('doc_id fehlt.');
        }

        return $this->createForDocument($docId);
    }

    /**
     * Legt die Frist für ein paperless-Dokument an, falls noch keine existiert.
     *
     * @throws Error
     */
    public function createForDocument(int $docId, string $quelle = 'paperless-Workflow'): stdClass
    {
        $existing = $this->findTask($docId);

        if ($existing) {
            return (object) ['status' => 'vorhanden', 'taskId' => $existing->getId()];
        }

        $doc = $this->client->json('GET', "documents/$docId/", ['fields' => 'id,title,created,added,tags,correspondent']);

        $ablage = $this->client->tagId(\Espo\Modules\Betreuung\Tools\Paperless\Kennzeichen::ABLAGE_TAG);

        if ($ablage && in_array($ablage, $doc['tags'] ?? [], true)) {
            return (object) ['status' => 'ausgelassen', 'grund' => 'von EspoCRM abgelegt'];
        }
        $frist = $this->rechner->widerspruchsfrist((string) ($doc['created'] ?? $doc['added']));

        $persons = [];

        foreach ($this->entityManager->getRDBRepository('Betreuter')
            ->where(['paperlessTagId' => $doc['tags'] ?: [0]])
            ->find() as $p) {
            $persons[] = $p;
        }

        // Nur bei eindeutiger Zuordnung an die Person hängen.
        $person = count($persons) === 1 ? $persons[0] : null;

        $title = (string) $doc['title'];
        // Link ins Archiv des CRM statt in die Oberfläche von paperless (ADR 0024)
        $url = \Espo\Modules\Betreuung\Tools\Archiv\Archiv::adresse((string) $this->config->get('siteUrl'), (int) $docId);
        $abgelaufen = $frist['fristende'] < date('Y-m-d');

        $data = [
            'name' => mb_substr(($abgelaufen ? 'ABGELAUFEN? ' : '') . "Widerspruchsfrist prüfen: $title", 0, 255),
            'status' => 'Not Started',
            'priority' => $abgelaufen ? 'Urgent' : 'High',
            'dateStartDate' => $frist['vorfrist'],
            'dateEndDate' => $frist['fristende'],
            'fristart' => self::FRISTART,
            'paperlessDokumentId' => $docId,
            'description' => $this->describe($frist, $url, $quelle),
            'createdById' => 'system',
        ];

        // Vorgang, wenn möglich: wie der Posteingang ihn für Post dieses Absenders vorschlagen würde
        $vorgang = null;
        $absender = $person ? $this->korrespondenten->eintragFuer($doc['correspondent'] ?? null) : null;

        if ($absender) {
            $vorgang = $this->vorschlag->vorschlag($person, $absender)['case'] ?? null;
        }

        if ($vorgang) {
            $data += [
                'parentType' => 'Case',
                'parentId' => $vorgang->getId(),
                'assignedUserId' => $person->get('assignedUserId'),
                'teamsIds' => $person->getLinkMultipleIdList('teams'),
            ];
        } elseif ($person) {
            $data += [
                'parentType' => 'Betreuter',
                'parentId' => $person->getId(),
                'assignedUserId' => $person->get('assignedUserId'),
                'teamsIds' => $person->getLinkMultipleIdList('teams'),
            ];
        }

        $task = $this->entityManager->createEntity('Task', $data);

        $this->log->info("Betreuung: Widerspruchsfrist für paperless-Dokument $docId angelegt ({$frist['fristende']}).");

        return (object) ['status' => 'angelegt', 'taskId' => $task->getId(), 'fristende' => $frist['fristende']];
    }

    /**
     * Legt den paperless-Workflow an (bzw. neu an) und erzeugt bei Bedarf das Geheimnis.
     *
     * @throws Error
     */
    public function setupWorkflow(): stdClass
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');

        if (!$integration || !$integration->get('enabled')) {
            throw new Error('Zuerst paperless-ngx unter Administration → Integrationen verbinden.');
        }

        $secret = (string) ($integration->get('webhookSecret') ?? '');

        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            $integration->set('webhookSecret', $secret);
            $this->entityManager->saveEntity($integration);
        }

        $espoUrl = rtrim((string) ($integration->get('espoUrl') ?: $this->config->get('siteUrl')), '/');

        if ($espoUrl === '') {
            throw new Error('EspoCRM-Adresse für paperless fehlt (Integrationen → paperless-ngx).');
        }

        $url = "$espoUrl/api/v1/Betreuung/paperless/webhook";

        foreach ($this->client->all('workflows/') as $workflow) {
            if (($workflow['name'] ?? '') === self::WORKFLOW_NAME) {
                $this->client->json('DELETE', "workflows/{$workflow['id']}/");
            }
        }

        $workflow = $this->client->json('POST', 'workflows/', [], [
            'name' => self::WORKFLOW_NAME,
            'order' => 100,
            'enabled' => true,
            'triggers' => [[
                'type' => self::TRIGGER_DOCUMENT_ADDED,
                'sources' => [1, 2, 3, 4],
                'matching_algorithm' => self::MATCH_REGEX,
                'match' => self::MATCH,
                'is_insensitive' => true,
            ]],
            'actions' => [[
                'type' => self::ACTION_WEBHOOK,
                'webhook' => [
                    'url' => $url,
                    'use_params' => true,
                    'as_json' => true,
                    'params' => ['doc_id' => '{{ doc_id }}'],
                    'headers' => [self::HEADER => $secret],
                    'include_document' => false,
                ],
            ]],
        ]);

        return (object) ['workflowId' => $workflow['id'] ?? null, 'url' => $url];
    }

    /**
     * Sicherheitsnetz: paperless wiederholt einen Webhook nicht, wenn EspoCRM gar nicht
     * erreichbar war. Dieser Abgleich (geplanter Job) prüft die Posteingangs-Dokumente der
     * letzten Tage mit derselben Regel und legt fehlende Fristen nach.
     *
     * @return int Anzahl nachgeholter Fristen
     * @throws Error
     */
    public function catchUp(int $days = 60): int
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');

        // Nur aktiv, wenn der Fristen-Webhook eingerichtet wurde.
        if (!$integration || !$integration->get('enabled') || !$integration->get('webhookSecret')) {
            return 0;
        }

        $docs = $this->client->all('documents/', [
            'is_in_inbox' => 'true',
            'added__date__gte' => date('Y-m-d', strtotime("-$days days")),
            'fields' => 'id,content',
        ]);

        $count = 0;

        foreach ($docs as $doc) {
            if ($this->findTask((int) $doc['id'])) {
                continue;
            }

            if (!preg_match('/' . str_replace('/', '\\/', self::MATCH) . '/iu', (string) ($doc['content'] ?? ''))) {
                continue;
            }

            $this->createForDocument((int) $doc['id'], 'Abgleich, Webhook war nicht angekommen');
            $count++;
        }

        if ($count) {
            $this->log->warning("Betreuung: $count Widerspruchsfrist(en) nachgeholt – der paperless-Webhook hat EspoCRM nicht erreicht.");
        }

        return $count;
    }

    public function findTask(int $docId): ?Entity
    {
        return $this->entityManager->getRDBRepository('Task')
            ->where(['paperlessDokumentId' => $docId, 'fristart' => self::FRISTART])
            ->findOne();
    }

    /**
     * @param array{bescheid: string, bekanntgabe: string, fristende: string, vorfrist: string, verschoben: ?string} $f
     */
    private function describe(array $f, string $url, string $quelle): string
    {
        $d = fn (string $iso) => date('d.m.Y', strtotime($iso));

        $text = "Automatisch angelegt beim Einlesen ($quelle).\n\n"
            . "Bescheiddatum laut Dokument: {$d($f['bescheid'])}\n"
            . "Bekanntgabe (§ 37 Abs. 2 SGB X, 4. Tag): {$d($f['bekanntgabe'])}\n"
            . "Fristende (§ 84 Abs. 1, § 64 SGG): {$d($f['fristende'])}"
            . ($f['verschoben'] ? " (verschoben wegen {$f['verschoben']})" : '') . "\n"
            . "Vorfrist: {$d($f['vorfrist'])}\n\n"
            . "BITTE PRÜFEN: Stimmt das Bescheiddatum? Datum der Aufgabe zur Post oder abweichender "
            . "Zugang? Landesfeiertage? Verlangt die Rechtsbehelfsbelehrung etwas anderes "
            . "(z. B. Klage statt Widerspruch, andere Frist)?\n\n"
            . "Dokument: $url";

        return $text;
    }
}
