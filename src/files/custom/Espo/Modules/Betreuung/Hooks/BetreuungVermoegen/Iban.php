<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungVermoegen;

use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Finanzen\Iban as Pruefung;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * IBAN des Kontos (Plan 28): geprüft und kompakt; fehlt sie und ist die „Nummer“ eine gültige IBAN, wird diese übernommen.
 */
class Iban implements BeforeSave
{
    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $iban = trim((string) $entity->get('iban'));

        if ($iban !== '') {
            Pruefung::gueltig($iban) || throw new BadRequest('Ungültige IBAN: ' . Pruefung::anzeige(strtoupper($iban)) . ' (Prüfziffer oder Format).');
            $entity->set('iban', Pruefung::kompakt($iban));
        } elseif (Pruefung::gueltig((string) $entity->get('nummer'))) {
            $entity->set('iban', Pruefung::kompakt((string) $entity->get('nummer')));
        } else {
            $entity->set('iban', null);
        }
    }
}
