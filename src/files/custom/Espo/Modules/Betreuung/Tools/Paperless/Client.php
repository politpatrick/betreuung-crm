<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Paperless;

use Espo\Core\Exceptions\Error;
use Espo\ORM\EntityManager;

/**
 * Minimal client for the paperless-ngx REST API (API version 10).
 * Connection data comes from Administration → Integrations → paperless-ngx.
 */
class Client
{
    private const API_VERSION = '10';
    private const TIMEOUT = 30;

    public function __construct(private EntityManager $entityManager) {}

    public function isEnabled(): bool
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');

        return $integration && $integration->get('enabled') && $integration->get('url') && $integration->get('token');
    }

    /**
     * Adresse der paperless-Oberfläche – nur noch für die Einrichtung („Verwaltung in paperless“); Dokumente öffnet das
     * Archiv im CRM (Archiv::adresse).
     */
    public function getPublicUrl(): string
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');
        $url = $integration?->get('publicUrl') ?: $integration?->get('url') ?: '';

        return rtrim((string) $url, '/');
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     * @throws Error
     */
    public function json(string $method, string $path, array $query = [], ?array $body = null): array
    {
        [$status, , $raw] = $this->send($method, $path, $query, $body);

        if ($status === 204 || $raw === '') {
            return [];
        }

        $data = json_decode($raw, true);

        if (!is_array($data)) {
            throw new Error("paperless-ngx: unerwartete Antwort von $path.");
        }

        return $data;
    }

    /**
     * Fetch every page of a list endpoint.
     *
     * @param array<string, scalar|null> $query
     * @return array<int, array<string, mixed>>
     * @throws Error
     */
    public function all(string $path, array $query = []): array
    {
        $list = [];
        $query['page_size'] = 100;
        $query['page'] = 1;

        do {
            $data = $this->json('GET', $path, $query);
            $list = array_merge($list, $data['results'] ?? []);
            $query['page']++;
        } while (!empty($data['next']) && $query['page'] < 100);

        return $list;
    }

    /**
     * Id eines Tags nach Namen, auf Wunsch angelegt (für alle sichtbar).
     *
     * @throws Error
     */
    public function tagId(string $name, bool $anlegen = false): ?int
    {
        $tag = $this->json('GET', 'tags/', ['name__iexact' => $name, 'page_size' => 1])['results'][0] ?? null;

        if (!$tag && $anlegen) {
            $tag = $this->json('POST', 'tags/', [], ['name' => $name, 'matching_algorithm' => 0, 'owner' => null, 'color' => '#7f8c8d']);
        }

        return $tag ? (int) $tag['id'] : null;
    }

    /** Dokumenttyp nach Namen (auf Wunsch angelegt, ohne automatische Zuordnung). */
    public function dokumenttypId(string $name, bool $anlegen = false): ?int
    {
        $typ = $this->json('GET', 'document_types/', ['name__iexact' => $name, 'page_size' => 1])['results'][0] ?? null;

        if (!$typ && $anlegen) {
            $typ = $this->json('POST', 'document_types/', [], ['name' => $name, 'matching_algorithm' => 0, 'owner' => null]);
        }

        return $typ ? (int) $typ['id'] : null;
    }

    /**
     * Datei hochladen (multipart), z. B. documents/post_document/.
     *
     * @param array<string, scalar|list<scalar>> $felder
     * @return string Antwort (bei post_document die Task-ID)
     * @throws Error
     */
    public function upload(string $path, string $dateiname, string $inhalt, array $felder): string
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');

        if (!$integration || !$integration->get('enabled')) {
            throw new Error('paperless-ngx ist nicht verbunden (Administration → Integrationen → paperless-ngx).');
        }

        // Multipart von Hand: paperless erwartet wiederholte Felder (tags=1&tags=2), was PHPs Array-Form nicht kann.
        $grenze = 'betreuung' . bin2hex(random_bytes(8));
        $teile = [];

        foreach ($felder as $k => $v) {
            foreach ((array) $v as $einzeln) {
                $teile[] = "--$grenze\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$einzeln\r\n";
            }
        }

        $name = str_replace(['"', "\r", "\n"], '', $dateiname);
        $teile[] = "--$grenze\r\nContent-Disposition: form-data; name=\"document\"; filename=\"$name\"\r\n"
            . "Content-Type: application/octet-stream\r\n\r\n$inhalt\r\n";
        $body = implode('', $teile) . "--$grenze--\r\n";

        $ch = curl_init(rtrim((string) $integration->get('url'), '/') . '/api/' . ltrim($path, '/'));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json; version=' . self::API_VERSION,
                'Authorization: Token ' . $integration->get('token'),
                "Content-Type: multipart/form-data; boundary=$grenze",
            ],
            CURLOPT_TIMEOUT => 120,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false || $status >= 400) {
            throw new Error("paperless-ngx: Hochladen fehlgeschlagen (HTTP $status) " . mb_substr((string) $raw, 0, 300));
        }

        return trim((string) $raw, "\" \n");
    }

    /**
     * @param array<string, scalar|null> $query z. B. ['version' => 12] für eine frühere Fassung
     * @return array{string, string} [contentType, body]
     * @throws Error
     */
    public function binary(string $path, array $query = []): array
    {
        [, $contentType, $raw] = $this->send('GET', $path, $query);

        return [$contentType, $raw];
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<string, mixed>|null $body
     * @return array{int, string, string}
     * @throws Error
     */
    private function send(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $integration = $this->entityManager->getEntityById('Integration', 'Paperless');

        if (!$integration || !$integration->get('enabled')) {
            throw new Error('paperless-ngx ist nicht verbunden (Administration → Integrationen → paperless-ngx).');
        }

        $url = rtrim((string) $integration->get('url'), '/') . '/api/' . ltrim($path, '/');

        if ($query) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Accept: application/json; version=' . self::API_VERSION,
            'Authorization: Token ' . $integration->get('token'),
        ];

        $ch = curl_init($url);

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $error = curl_error($ch);

        if ($raw === false) {
            throw new Error("paperless-ngx ist nicht erreichbar ($error). Läuft der Dienst?");
        }

        if ($status === 401 || $status === 403) {
            throw new Error('paperless-ngx lehnt den Zugriff ab. API-Token in den Integrationen prüfen.');
        }

        if ($status === 404) {
            throw new Error("paperless-ngx: nicht gefunden ($path). Wurde das Dokument dort gelöscht?");
        }

        if ($status >= 400) {
            throw new Error("paperless-ngx meldet Fehler $status bei $path: " . mb_substr((string) $raw, 0, 300));
        }

        return [$status, $contentType, (string) $raw];
    }
}
