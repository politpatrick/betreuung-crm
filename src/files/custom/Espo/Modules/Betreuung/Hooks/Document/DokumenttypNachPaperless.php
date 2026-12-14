<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Document;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Core\Utils\Log;
use Espo\Modules\Betreuung\Tools\Paperless\DokumenttypAbgleich;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;
use Throwable;

/**
 * Geänderten Dokumenttyp sofort nach paperless schreiben (nicht, wenn die Änderung von dort kam).
 */
class DokumenttypNachPaperless implements AfterSave
{
    public function __construct(
        private DokumenttypAbgleich $abgleich,
        private Log $log,
    ) {}

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        if ($options->get(DokumenttypAbgleich::OPTION) || !$entity->get('paperlessId') || !$entity->isAttributeChanged('dokumenttyp')) {
            return;
        }

        try {
            $this->abgleich->nachPaperless($entity);
        } catch (Throwable $e) {
            // Der nächtliche Abgleich gleicht wieder an (paperless führt) – darum hier nur protokollieren
            $this->log->warning('Betreuung: Dokumenttyp für paperless-Dokument ' . $entity->get('paperlessId')
                . ' nicht übertragen: ' . $e->getMessage());
        }
    }
}
