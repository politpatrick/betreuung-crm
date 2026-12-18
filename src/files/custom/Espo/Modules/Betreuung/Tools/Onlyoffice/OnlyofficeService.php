<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Onlyoffice;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Core\Utils\Config;
use Espo\Core\Utils\Log;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * ONLYOFFICE Docs (Community Edition) als Editor für Dokumente in EspoCRM.
 *
 *  - Editor: Der Browser lädt api.js vom Document Server und bekommt eine mit JWT signierte Konfiguration.
 *  - Datei: Der Document Server holt die Datei über einen Einstiegspunkt mit befristetem HMAC-Token.
 *  - Speichern: Der Document Server meldet sich am Rückkanal (JWT-geprüft), EspoCRM lädt die geänderte Datei
 *    und hängt sie als neue Fassung an das Dokument.
 *  - PDF: Umwandlung für das Archiv (paperless). Jedes PDF lässt sich ausfüllen, markieren und kommentieren (PDF-Editor
 *    von ONLYOFFICE); liegt es in paperless, entsteht beim Speichern dort eine neue Fassung, das Original bleibt erhalten.
 *
 * Briefe aus Vorlagen erzeugt der BriefService (Tools/Brief).
 */
class OnlyofficeService
{
    public const INTEGRATION = 'Onlyoffice';
    private const TOKEN_GUELTIG = 86400;

    private const TYPEN = [
        'docx' => 'word', 'doc' => 'word', 'odt' => 'word', 'rtf' => 'word', 'txt' => 'word',
        'xlsx' => 'cell', 'xls' => 'cell', 'ods' => 'cell', 'csv' => 'cell',
        'pptx' => 'slide', 'ppt' => 'slide', 'odp' => 'slide',
        'pdf' => 'pdf',
    ];
    private const BEARBEITBAR = ['docx', 'xlsx', 'pptx', 'pdf'];

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
        private Config $config,
        private Log $log,
        private Jwt $jwt,
        private Client $client,
    ) {}

    /**
     * Editor-Konfiguration für ein Dokument.
     *
     * @throws Forbidden
     * @throws NotFound
     * @throws BadRequest
     * @throws Error
     */
    public function editor(string $documentId): stdClass
    {
        $s = $this->settings();
        $doc = $this->entityManager->getEntityById('Document', $documentId);

        if (!$doc) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($doc)) {
            throw new Forbidden();
        }

        $att = $doc->get('fileId') ? $this->entityManager->getEntityById('Attachment', $doc->get('fileId')) : null;
        $att ??= $doc->get('paperlessId') ? $this->ausPaperless($doc) : null;

        if (!$att) {
            throw new BadRequest('Das Dokument hat keine Datei.');
        }

        $ext = strtolower(pathinfo((string) $att->get('name'), PATHINFO_EXTENSION));

        if (!isset(self::TYPEN[$ext])) {
            throw new BadRequest("Dateien vom Typ .$ext kann ONLYOFFICE nicht öffnen.");
        }

        // PDFs lassen sich ausfüllen und kommentieren (Wunsch des Nutzers, 18.12.2026; vorher nur PDFs aus Formularen)
        $bearbeiten = in_array($ext, self::BEARBEITBAR, true) && $this->acl->checkEntityEdit($doc);

        if (!$doc->get('onlyofficeKey')) {
            $doc->set('onlyofficeKey', $this->neuerKey());
            $this->entityManager->saveEntity($doc, ['skipModifiedBy' => true, 'silent' => true]);
        }

        $config = [
            'documentType' => self::TYPEN[$ext],
            'document' => [
                'fileType' => $ext,
                'key' => $doc->get('onlyofficeKey'),
                'title' => $att->get('name'),
                'url' => $s['espoUrl'] . '/?entryPoint=betreuungOnlyofficeDatei&id=' . $att->getId()
                    . '&t=' . $this->dateiToken($att->getId()),
                'permissions' => ['edit' => $bearbeiten, 'fillForms' => $bearbeiten, 'download' => true, 'print' => true, 'comment' => $bearbeiten],
            ],
            'editorConfig' => [
                'mode' => $bearbeiten ? 'edit' : 'view',
                'lang' => 'de',
                'region' => 'de-DE',
                'user' => ['id' => $this->user->getId(), 'name' => $this->user->get('name')],
                'customization' => ['forcesave' => true, 'compactHeader' => true],
            ],
        ];

        if ($bearbeiten) {
            $config['editorConfig']['callbackUrl'] = $s['espoUrl'] . '/api/v1/Betreuung/onlyoffice/rueckmeldung?dokument='
                . urlencode($doc->getId());
        }

        $config['token'] = $this->jwt->encode($config, $s['secret']);

        return (object) [
            'apiUrl' => $s['url'] . '/web-apps/apps/api/documents/api.js',
            'config' => $config,
            'documentName' => $doc->get('name'),
        ];
    }

    /**
     * Rückmeldung des Document Servers (ohne Anmeldung, durch JWT gesichert).
     *
     * @throws Forbidden
     * @throws Error
     */
    public function rueckmeldung(string $documentId, stdClass $body, ?string $authorization): void
    {
        $s = $this->settings();
        $daten = null;

        if (!empty($body->token)) {
            $daten = $this->jwt->decode((string) $body->token, $s['secret']);
        } elseif ($authorization && str_starts_with($authorization, 'Bearer ')) {
            $daten = $this->jwt->decode(substr($authorization, 7), $s['secret'])['payload'] ?? null;
        }

        if (!is_array($daten)) {
            throw new Forbidden('ONLYOFFICE: Rückmeldung nicht signiert.');
        }

        $status = (int) ($daten['status'] ?? 0);

        if (!in_array($status, [2, 6], true)) {
            return; // 1 = wird bearbeitet, 4 = ohne Änderung geschlossen, 3/7 = Fehler beim Speichern
        }

        $doc = $this->entityManager->getEntityById('Document', $documentId);

        if (!$doc || ($daten['key'] ?? null) !== $doc->get('onlyofficeKey')) {
            $this->log->warning("Betreuung/ONLYOFFICE: Rückmeldung für unbekannte Sitzung (Dokument $documentId) verworfen.");

            return;
        }

        $url = (string) ($daten['url'] ?? '');

        if ($s['internalUrl'] && str_starts_with($url, $s['url'])) {
            $url = $s['internalUrl'] . substr($url, strlen($s['url']));
        }

        $inhalt = $this->lade($url);
        $alt = $this->entityManager->getEntityById('Attachment', (string) $doc->get('fileId'));

        $neu = $this->entityManager->createEntity('Attachment', [
            'name' => $alt?->get('name') ?? ($doc->get('name') . '.docx'),
            'type' => $alt?->get('type') ?? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'role' => 'Attachment',
            'relatedType' => 'Document',
            'relatedId' => $doc->getId(),
            'field' => 'file',
            'contents' => $inhalt,
        ]);

        $doc->set('fileId', $neu->getId());

        if ($status === 2) {
            // Sitzung beendet: nächste Bearbeitung startet mit der gespeicherten Fassung.
            $doc->set('onlyofficeKey', $this->neuerKey());
        }

        $userId = $daten['users'][0] ?? null;
        $bearbeiter = $userId ? $this->entityManager->getEntityById('User', $userId) : null;

        // Sitzung beendet (Status 2): Liegt das Dokument in paperless, entsteht dort eine neue Fassung
        // (Hook Document/PaperlessFassung). Zwischenspeichern (Status 6) erzeugt keine.
        $this->entityManager->saveEntity($doc, array_filter([
            'modifiedById' => $bearbeiter?->getId(),
            'betreuungNeueFassung' => $status === 2 ? ($bearbeiter?->get('name') ?? true) : null,
        ]));
    }

    /**
     * Wandelt eine Office-Datei mit dem Document Server in PDF um.
     *
     * @throws Error
     */
    public function zuPdf(Entity $attachment): string
    {
        $s = $this->settings();
        $ext = strtolower(pathinfo((string) $attachment->get('name'), PATHINFO_EXTENSION));
        $anfrage = [
            'async' => false,
            'filetype' => $ext,
            'outputtype' => 'pdf',
            'key' => $this->neuerKey(),
            'title' => (string) $attachment->get('name'),
            'url' => $s['espoUrl'] . '/?entryPoint=betreuungOnlyofficeDatei&id=' . $attachment->getId()
                . '&t=' . $this->dateiToken($attachment->getId()),
        ];
        $anfrage['token'] = $this->jwt->encode($anfrage, $s['secret']);

        $ch = curl_init(($s['internalUrl'] ?: $s['url']) . '/converter');
        curl_setopt_array($ch, [
            CURLOPT_POSTFIELDS => json_encode($anfrage),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
        ]);
        $antwort = json_decode((string) curl_exec($ch), true);

        if (empty($antwort['endConvert']) || empty($antwort['fileUrl'])) {
            throw new Error('ONLYOFFICE: Umwandlung in PDF fehlgeschlagen (' . json_encode($antwort) . ').');
        }

        $url = (string) $antwort['fileUrl'];

        if ($s['internalUrl'] && str_starts_with($url, $s['url'])) {
            $url = $s['internalUrl'] . substr($url, strlen($s['url']));
        }

        return $this->lade($url);
    }

    public function dateiToken(string $attachmentId): string
    {
        $bis = time() + self::TOKEN_GUELTIG;

        return $bis . '.' . hash_hmac('sha256', "$attachmentId|$bis", $this->settings(false)['secret']);
    }

    public function pruefeDateiToken(string $attachmentId, string $token): bool
    {
        [$bis, $sig] = array_pad(explode('.', $token, 2), 2, '');
        $secret = $this->settings(false)['secret'];

        return $secret !== '' && (int) $bis >= time()
            && hash_equals(hash_hmac('sha256', "$attachmentId|$bis", $secret), $sig);
    }

    /**
     * @throws Error
     */
    /**
     * Datei eines Dokuments, das nur in paperless liegt (z. B. aus dem Posteingang): aktuelle Fassung als PDF holen und
     * als Datei des Dokuments merken. paperlessDateiId = diese Datei, also „gleich wie in paperless“ – erst gespeicherte
     * Änderungen werden zur neuen Fassung (Hook Document/PaperlessFassung).
     *
     * @throws Error
     */
    private function ausPaperless(Entity $doc): Entity
    {
        [, $inhalt] = $this->client->binary('documents/' . (int) $doc->get('paperlessId') . '/download/');
        $name = trim((string) preg_replace('/[^\pL\pN._ -]+/u', '-', (string) $doc->get('name')), ' -') ?: 'Dokument';
        $att = $this->entityManager->createEntity('Attachment', ['name' => mb_substr($name, 0, 120) . '.pdf', 'type' => 'application/pdf',
            'role' => 'Attachment', 'relatedType' => 'Document', 'relatedId' => $doc->getId(), 'field' => 'file', 'contents' => $inhalt]);
        $doc->set(['fileId' => $att->getId(), 'paperlessDateiId' => $att->getId()]);
        $this->entityManager->saveEntity($doc, ['skipHooks' => true, 'silent' => true, 'skipModifiedBy' => true]);

        return $att;
    }

    private function lade(string $url): string
    {
        if (!preg_match('#^https?://#', $url)) {
            throw new Error('ONLYOFFICE: ungültige Download-Adresse.');
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => false]);
        $inhalt = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($inhalt === false || $status !== 200 || $inhalt === '') {
            throw new Error("ONLYOFFICE: geänderte Datei nicht abrufbar (HTTP $status, " . curl_error($ch) . ').');
        }

        return $inhalt;
    }

    private function neuerKey(): string
    {
        return bin2hex(random_bytes(12));
    }

    /**
     * @return array{url: string, internalUrl: string, espoUrl: string, secret: string}
     * @throws Error
     */
    private function settings(bool $pflicht = true): array
    {
        $i = $this->entityManager->getEntityById('Integration', self::INTEGRATION);
        $s = [
            'url' => rtrim((string) $i?->get('ooUrl'), '/'),
            'internalUrl' => rtrim((string) $i?->get('ooInternalUrl'), '/'),
            'espoUrl' => rtrim((string) ($i?->get('ooEspoUrl') ?: $this->config->get('siteUrl')), '/'),
            'secret' => (string) $i?->get('ooSecret'),
        ];

        if ($pflicht && (!$i || !$i->get('enabled') || $s['url'] === '' || $s['secret'] === '')) {
            throw new Error('ONLYOFFICE ist nicht eingerichtet (Administration → Integrationen → ONLYOFFICE).');
        }

        return $s;
    }
}
