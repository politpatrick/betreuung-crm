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
use Espo\Core\Exceptions\NotFound;
use Espo\Core\Acl;
use Espo\Modules\Betreuung\Tools\Onlyoffice\OnlyofficeService;
use Espo\Modules\Betreuung\Tools\Posteingang\Service as Posteingang;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * „In paperless ablegen“: Die Datei eines Dokuments kommt als PDF (Office-Dateien über ONLYOFFICE
 * umgewandelt) nach paperless – mit Personen-Tags, Korrespondent (Gegenseite), Vorgang und Datum,
 * gekennzeichnet als „EspoCRM-Ablage“, damit es weder im Posteingang landet noch eine Frist auslöst.
 * Liegt das Dokument schon dort und hat sich die Datei geändert, entsteht eine neue Fassung
 * (paperless 3: update_version), Metadaten und frühere Fassungen bleiben.
 */
class DokumentArchiv
{
    private const DIREKT = ['pdf', 'png', 'jpg', 'jpeg', 'tif', 'tiff', 'webp', 'gif'];
    private const OFFICE = ['docx', 'doc', 'odt', 'rtf', 'txt', 'xlsx', 'xls', 'ods', 'csv', 'pptx', 'ppt', 'odp'];
    private const WARTEN_SEKUNDEN = 90;

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private Client $client,
        private TagSync $tagSync,
        private KorrespondentSync $korrespondenten,
        private OnlyofficeService $onlyoffice,
        private Posteingang $posteingang,
    ) {}

    /**
     * @return array{paperlessId: int}
     * @throws BadRequest
     * @throws Forbidden
     * @throws NotFound
     * @throws Error
     */
    public function ablegen(string $documentId): array
    {
        $doc = $this->entityManager->getEntityById('Document', $documentId);

        if (!$doc) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityEdit($doc)) {
            throw new Forbidden();
        }

        if ($doc->get('paperlessId')) {
            return $this->neueFassung($doc);
        }

        $att = $doc->get('fileId') ? $this->entityManager->getEntityById('Attachment', $doc->get('fileId')) : null;

        if (!$att) {
            throw new BadRequest('Das Dokument hat keine Datei.');
        }

        $personen = $this->entityManager->getRDBRepository('Document')->getRelation($doc, 'betreute')->find();
        $tags = [(int) $this->client->tagId(Posteingang::ABLAGE_TAG, true)];

        foreach ($personen as $p) {
            $tags[] = (int) ($p->get('paperlessTagId') ?: $this->tagSync->sync($p));
        }

        if (count($tags) < 2) {
            throw new BadRequest('Bitte das Dokument zuerst einer betreuten Person zuordnen.');
        }

        [$name, $inhalt] = $this->alsPdf($att);
        $felder = [
            'title' => mb_substr((string) $doc->get('name'), 0, 128),
            'created' => $doc->get('dokumentDatum') ?: date('Y-m-d'),
            'tags' => array_values(array_unique(array_filter($tags))),
        ];
        $korrespondent = $this->gegenseite($doc);

        if ($korrespondent) {
            $felder['correspondent'] = $korrespondent;
        }

        $paperlessId = $this->hochladen($name, $inhalt, $felder, $doc->get('vorgangId'));

        $doc->set(['paperlessId' => $paperlessId, 'paperlessDateiId' => $att->getId()]);
        $this->entityManager->saveEntity($doc, ['skipHooks' => true]);

        return ['paperlessId' => $paperlessId];
    }

    /**
     * Datei als abgelegtes Dokument nach paperless: hochladen, auf die Verarbeitung warten, Posteingangs-Tags wieder ab
     * (die Tags aus $felder bleiben), Vorgang setzen. Auch für E-Mails der Akte (Plan 12).
     *
     * @param array<string, scalar|list<scalar>> $felder title, created, tags, correspondent
     * @return int paperless-Nummer
     * @throws Error
     */
    public function hochladen(string $name, string $inhalt, array $felder, ?string $vorgangId = null): int
    {
        $paperlessId = $this->warteAufDokument($this->client->upload('documents/post_document/', $name, $inhalt, $felder));
        $neu = $this->client->json('GET', "documents/$paperlessId/", ['fields' => 'id,tags,custom_fields']);
        $patch = ['tags' => array_values(array_unique(array_merge(
            array_diff($neu['tags'] ?? [], $this->inboxTagIds()),
            (array) ($felder['tags'] ?? [])
        )))];

        if ($vorgangId) {
            $feld = $this->posteingang->vorgangFeldId();
            $patch['custom_fields'] = array_values(array_merge(
                array_filter($neu['custom_fields'] ?? [], fn ($cf) => (int) $cf['field'] !== $feld),
                [['field' => $feld, 'value' => $vorgangId]]
            ));
        }

        $this->client->json('PATCH', "documents/$paperlessId/", [], $patch);

        return $paperlessId;
    }

    /**
     * Geänderte Datei eines schon abgelegten Dokuments als neue Fassung in paperless ablegen.
     *
     * @return array{paperlessId: int, fassung: true}
     * @throws BadRequest
     * @throws Error
     */
    public function neueFassung(Entity $doc, ?string $bearbeiter = null): array
    {
        $paperlessId = (int) $doc->get('paperlessId');
        $att = $doc->get('fileId') ? $this->entityManager->getEntityById('Attachment', $doc->get('fileId')) : null;

        if (!$paperlessId || !$att) {
            throw new BadRequest('Das Dokument liegt nicht in paperless oder hat keine Datei.');
        }

        if ($doc->get('paperlessDateiId') === $att->getId()) {
            throw new BadRequest("Die Datei in paperless (Nr. $paperlessId) ist schon aktuell.");
        }

        [$name, $inhalt] = $this->alsPdf($att);
        $label = 'Fassung vom ' . date('d.m.Y H:i') . ($bearbeiter ? " – $bearbeiter" : '');

        $taskId = $this->client->upload("documents/$paperlessId/update_version/", $name, $inhalt, ['version_label' => mb_substr($label, 0, 100)]);
        $this->warteAufDokument($taskId);

        // Neue Fassungen dürfen das Dokument nicht in den Posteingang holen.
        $neu = $this->client->json('GET', "documents/$paperlessId/", ['fields' => 'id,tags']);
        $ohneEingang = array_values(array_diff($neu['tags'] ?? [], $this->inboxTagIds()));

        if ($ohneEingang !== array_values($neu['tags'] ?? [])) {
            $this->client->json('PATCH', "documents/$paperlessId/", [], ['tags' => $ohneEingang]);
        }

        $doc->set('paperlessDateiId', $att->getId());
        $this->entityManager->saveEntity($doc, ['skipHooks' => true]);

        return ['paperlessId' => $paperlessId, 'fassung' => true];
    }

    /**
     * Korrespondent in paperless = Gegenseite: bei Eingang der Absender, sonst der Empfänger.
     */
    private function gegenseite(Entity $doc): ?int
    {
        $feld = $doc->get('richtung') === 'Eingang' ? 'absender' : 'empfaenger';
        $typ = (string) $doc->get($feld . 'Type');

        if (!in_array($typ, KorrespondentSync::TYPEN, true)) {
            return null;
        }

        $e = $this->entityManager->getEntityById($typ, (string) $doc->get($feld . 'Id'));

        return $e ? ($e->get('paperlessKorrespondentId') ?: $this->korrespondenten->sync($e)) : null;
    }

    /**
     * @return array{string, string} [Dateiname, Inhalt]
     * @throws BadRequest
     * @throws Error
     */
    private function alsPdf(Entity $att): array
    {
        $name = (string) $att->get('name');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (in_array($ext, self::DIREKT, true)) {
            return [$name, $this->entityManager->getRDBRepository('Attachment')->getContents($att)];
        }

        if (in_array($ext, self::OFFICE, true)) {
            return [pathinfo($name, PATHINFO_FILENAME) . '.pdf', $this->onlyoffice->zuPdf($att)];
        }

        throw new BadRequest("Dateien vom Typ .$ext kann paperless nicht ablegen.");
    }

    /**
     * paperless verarbeitet Uploads im Hintergrund; auf die Dokumentnummer warten.
     *
     * @throws Error
     */
    private function warteAufDokument(string $taskId): int
    {
        for ($i = 0; $i < self::WARTEN_SEKUNDEN; $i++) {
            // paperless 2.x: Liste, SUCCESS, related_document; 3.x: Seiten, success, related_document_ids
            $antwort = $this->client->json('GET', 'tasks/', ['task_id' => $taskId]);
            $task = ($antwort['results'] ?? $antwort)[0] ?? null;
            $status = strtoupper((string) ($task['status'] ?? ''));
            $dokumentId = $task['related_document'] ?? ($task['related_document_ids'][0] ?? null);

            if ($status === 'SUCCESS' && $dokumentId) {
                return (int) $dokumentId;
            }

            if ($status === 'FAILURE') {
                $grund = $task['result'] ?? $task['result_data'] ?? 'unbekannter Fehler';

                throw new Error('paperless konnte das Dokument nicht einlesen: ' . (is_string($grund) ? $grund : json_encode($grund)));
            }

            sleep(1);
        }

        throw new Error('paperless verarbeitet das Dokument noch. Bitte in einigen Minuten in paperless prüfen, bevor du es erneut ablegst.');
    }

    /**
     * @return int[]
     */
    private function inboxTagIds(): array
    {
        return array_map('intval', array_column(
            array_filter($this->client->all('tags/'), fn ($t) => !empty($t['is_inbox_tag'])),
            'id'
        ));
    }
}
