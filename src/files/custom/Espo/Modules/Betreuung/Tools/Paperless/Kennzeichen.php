<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Paperless;

use Espo\Core\Exceptions\Error;

/**
 * Kennzeichen der Erweiterung in paperless: Tag „EspoCRM-Ablage“ (von EspoCRM abgelegt – nicht Posteingang, keine
 * Frist), Feld „EspoCRM-Vorgang“ am Dokument und die Posteingangs-Tags. Je Instanz zwischengespeichert.
 */
class Kennzeichen
{
    /** Tag an Dokumenten, die EspoCRM selbst in paperless abgelegt hat (nicht Posteingang, keine Frist). */
    public const ABLAGE_TAG = 'EspoCRM-Ablage';

    /** Felder der Dokumentlisten (Posteingang, Schriftstücke). */
    public const LISTENFELDER = 'id,title,created,added,tags,correspondent,document_type,original_file_name,page_count';

    /** paperless-Feld am Dokument mit der EspoCRM-ID des Vorgangs. */
    private const VORGANG_FELD = 'EspoCRM-Vorgang';

    private ?int $vorgangFieldId = null;

    /** @var ?int[] */
    private ?array $inboxTagIds = null;

    public function __construct(private Client $client) {}

    /**
     * Id des paperless-Felds „EspoCRM-Vorgang“ (bei Bedarf angelegt).
     *
     * @return ($create is true ? int : ?int)
     * @throws Error
     */
    public function vorgangFeldId(bool $create = true): ?int
    {
        if ($this->vorgangFieldId) {
            return $this->vorgangFieldId;
        }

        $found = $this->client->json('GET', 'custom_fields/', ['name__iexact' => self::VORGANG_FELD]);
        $field = ($found['results'] ?? [])[0] ?? null;

        if (!$field && $create) {
            $field = $this->client->json('POST', 'custom_fields/', [], ['name' => self::VORGANG_FELD, 'data_type' => 'string']);
        }

        return $this->vorgangFieldId = $field ? (int) $field['id'] : null;
    }

    /**
     * Tags, die paperless neuen Dokumenten gibt (Posteingang).
     *
     * @return int[]
     * @throws Error
     */
    public function inboxTagIds(): array
    {
        return $this->inboxTagIds ??= array_map('intval', array_column(
            array_filter($this->client->all('tags/'), fn ($t) => !empty($t['is_inbox_tag'])),
            'id'
        ));
    }
}
