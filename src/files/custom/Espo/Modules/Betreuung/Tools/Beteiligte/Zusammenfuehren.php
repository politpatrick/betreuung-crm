<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Beteiligte;

use Espo\Core\Action\Action;
use Espo\Core\Action\Actions\Merge;
use Espo\Core\Action\Data;
use Espo\Core\Action\Params;

/**
 * „Zusammenführen“ für Institutionen und Kontakte (recordDefs …actions.merge): EspoCRMs eigene Aktion, nur dass die
 * Löschsperre während des Zusammenführens ruht – die Rollen in den Akten wandern vorher zum Ziel (Spaltenzuordnung
 * Betreuter.institutionen/kontakte), der doppelte Eintrag wird danach gelöscht.
 */
class Zusammenfuehren implements Action
{
    public function __construct(private Merge $merge) {}

    public function process(Params $params, Data $data): void
    {
        Loeschsperre::waehrendZusammenfuehren(fn () => $this->merge->process($params, $data));
    }
}
