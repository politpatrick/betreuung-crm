<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Paperless;

use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Utils\Config;
use Espo\Modules\Betreuung\Tools\Fristen\WebhookService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Dokumenttyp zwischen CRM und paperless („soll sich gegenseitig pflegen und korrigieren“). paperless führt:
 *  - CRM → paperless sofort beim Speichern (Hook DokumenttypNachPaperless); ein neu getippter Typ wird dort angelegt.
 *  - paperless → CRM per Arbeitsablauf „EspoCRM: Dokumenttyp“ (Auslöser „Dokument aktualisiert“, Webhook) und
 *    nächtlich als Sicherheitsnetz (Job BetreuungDokumenttypAbgleich): übernimmt Änderungen und Umbenennungen.
 * Speichern aus paperless heraus trägt die Option OPTION, damit der Hook nicht zurückschreibt.
 */
class DokumenttypAbgleich
{
    public const OPTION = 'betreuungAusPaperless';
    public const WORKFLOW_NAME = 'EspoCRM: Dokumenttyp';
    private const TRIGGER_DOCUMENT_UPDATED = 3;
    private const ACTION_WEBHOOK = 4;
    private const STAPEL = 100;

    public function __construct(
        private Client $client,
        private EntityManager $entityManager,
        private Config $config,
    ) {}

    /**
     * Abweichungen zwischen CRM und paperless – paperless führt; Dokumente, die paperless nicht kennt, bleiben unberührt.
     *
     * @param array<string, array{0: int, 1: ?string}> $crm CRM-ID → [paperless-Nummer, Dokumenttyp]
     * @param array<int, ?int> $paperless paperless-Nummer → Typ-ID
     * @param array<int, string> $typen Typ-ID → Name
     * @return array<string, ?string> CRM-ID → neuer Dokumenttyp
     */
    public static function abweichungen(array $crm, array $paperless, array $typen): array
    {
        $aus = [];

        foreach ($crm as $id => [$nummer, $typ]) {
            if (!array_key_exists($nummer, $paperless)) {
                continue;
            }

            $soll = $paperless[$nummer] !== null ? ($typen[$paperless[$nummer]] ?? null) : null;

            if (mb_strtolower(trim((string) $soll)) !== mb_strtolower(trim((string) $typ))) {
                $aus[$id] = $soll;
            }
        }

        return $aus;
    }

    /**
     * Namen aller Dokumenttypen in paperless (für das Suchfeld am Dokument).
     *
     * @return list<string>
     */
    public function typen(): array
    {
        if (!$this->client->isEnabled()) {
            return [];
        }

        $namen = array_map(fn ($t) => (string) $t['name'], $this->client->all('document_types/', ['fields' => 'id,name', 'ordering' => 'name']));
        sort($namen, SORT_NATURAL | SORT_FLAG_CASE);

        return $namen;
    }

    /** Typ in paperless anlegen (gibt es ihn schon in anderer Schreibweise, gilt dessen Name). */
    public function anlegen(string $name): string
    {
        $name = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $name)), 0, 128);

        if ($name === '') {
            throw new BadRequest('Bitte einen Namen angeben.');
        }

        $id = $this->client->dokumenttypId($name, true);

        return (string) ($this->client->json('GET', "document_types/$id/", ['fields' => 'id,name'])['name'] ?? $name);
    }

    /** Dokumenttyp eines CRM-Dokuments nach paperless schreiben (leer = Typ entfernen). */
    public function nachPaperless(Entity $dokument): void
    {
        $nummer = (int) $dokument->get('paperlessId');

        if (!$nummer || !$this->client->isEnabled()) {
            return;
        }

        $name = trim((string) $dokument->get('dokumenttyp'));
        $this->client->json('PATCH', "documents/$nummer/", [], [
            'document_type' => $name !== '' ? $this->client->dokumenttypId($name, true) : null,
        ]);
    }

    /** Typ-ID für die Ablage in paperless (neu angelegt, falls es ihn noch nicht gibt). */
    public function typId(?string $name): ?int
    {
        $name = trim((string) $name);

        return $name !== '' ? $this->client->dokumenttypId($name, true) : null;
    }

    /**
     * Webhook „Dokument aktualisiert“ aus paperless.
     *
     * @throws Forbidden
     * @throws BadRequest
     */
    public function webhook(?string $secret, stdClass $payload): stdClass
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');
        $erwartet = (string) ($integration?->get('webhookSecret') ?? '');

        if (!$integration || !$integration->get('enabled') || $erwartet === '' || !hash_equals($erwartet, (string) $secret)) {
            throw new Forbidden('Webhook nicht autorisiert.');
        }

        $nummer = (int) ($payload->doc_id ?? 0);

        if ($nummer <= 0) {
            throw new BadRequest('doc_id fehlt.');
        }

        return (object) ['geaendert' => $this->abgleichen([$nummer])];
    }

    /**
     * CRM-Dokumente mit paperless abgleichen (ohne Angabe: alle mit paperless-Nummer).
     *
     * @param ?list<int> $nummern
     * @return int Anzahl geänderter CRM-Dokumente
     * @throws Error
     */
    public function abgleichen(?array $nummern = null): int
    {
        if (!$this->client->isEnabled()) {
            return 0;
        }

        $where = ['paperlessId!=' => null];

        if ($nummern !== null) {
            $where = ['paperlessId' => $nummern];
        }

        $dokumente = [];

        foreach ($this->entityManager->getRDBRepository('Document')->select(['id', 'paperlessId', 'dokumenttyp'])
            ->where($where)->find() as $d) {
            $dokumente[$d->getId()] = [(int) $d->get('paperlessId'), $d->get('dokumenttyp')];
        }

        if (!$dokumente) {
            return 0;
        }

        $typen = [];

        foreach ($this->client->all('document_types/', ['fields' => 'id,name']) as $t) {
            $typen[(int) $t['id']] = (string) $t['name'];
        }

        $paperless = [];

        foreach (array_chunk(array_values(array_unique(array_column($dokumente, 0))), self::STAPEL) as $teil) {
            foreach ($this->client->all('documents/', ['id__in' => implode(',', $teil), 'fields' => 'id,document_type']) as $p) {
                $paperless[(int) $p['id']] = isset($p['document_type']) ? (int) $p['document_type'] : null;
            }
        }

        $anzahl = 0;

        foreach (self::abweichungen($dokumente, $paperless, $typen) as $id => $typ) {
            $d = $this->entityManager->getEntityById('Document', $id);

            if ($d) {
                $d->set('dokumenttyp', $typ);
                $this->entityManager->saveEntity($d, [self::OPTION => true, 'silent' => true]);
                $anzahl++;
            }
        }

        return $anzahl;
    }

    /**
     * Arbeitsablauf in paperless, der jede Änderung an einem Dokument meldet (wiederholbar: ersetzt den vorhandenen).
     *
     * @throws Error
     */
    public function arbeitsablaufEinrichten(): void
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');

        if (!$integration || !$integration->get('enabled')) {
            return;
        }

        $secret = (string) ($integration->get('webhookSecret') ?? '');

        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            $integration->set('webhookSecret', $secret);
            $this->entityManager->saveEntity($integration);
        }

        $espoUrl = rtrim((string) ($integration->get('espoUrl') ?: $this->config->get('siteUrl')), '/');

        foreach ($this->client->all('workflows/') as $workflow) {
            if (($workflow['name'] ?? '') === self::WORKFLOW_NAME) {
                $this->client->json('DELETE', "workflows/{$workflow['id']}/");
            }
        }

        $this->client->json('POST', 'workflows/', [], [
            'name' => self::WORKFLOW_NAME,
            'order' => 110,
            'enabled' => true,
            'triggers' => [['type' => self::TRIGGER_DOCUMENT_UPDATED, 'matching_algorithm' => 0]],
            'actions' => [[
                'type' => self::ACTION_WEBHOOK,
                'webhook' => [
                    'url' => "$espoUrl/api/v1/Betreuung/paperless/dokumentGeaendert",
                    'use_params' => true,
                    'as_json' => true,
                    'params' => ['doc_id' => '{{ doc_id }}'],
                    'headers' => [WebhookService::HEADER => $secret],
                    'include_document' => false,
                ],
            ]],
        ]);
    }
}
