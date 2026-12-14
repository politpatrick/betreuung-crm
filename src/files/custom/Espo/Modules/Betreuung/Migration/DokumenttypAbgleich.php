<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\Utils\Config;
use Espo\Core\Utils\Config\ConfigWriter;
use Espo\Core\Utils\Log;
use Espo\Modules\Betreuung\Tools\Paperless\DokumenttypAbgleich as Abgleich;
use Throwable;

/**
 * Dokumenttyp (Bestand mitziehen): einmal die Typen aller abgelegten Dokumente aus paperless übernehmen und dort den
 * Arbeitsablauf einrichten, der Änderungen zurückmeldet. Ist paperless nicht erreichbar, beim nächsten Update erneut.
 */
class DokumenttypAbgleich implements Schritt
{
    public function __construct(
        private Abgleich $abgleich,
        private Config $config,
        private ConfigWriter $configWriter,
        private Log $log,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        if ($this->config->get('betreuungDokumenttypAbgleich')) {
            return;
        }

        try {
            $this->abgleich->arbeitsablaufEinrichten();
            $anzahl = $this->abgleich->abgleichen();
            $this->configWriter->set('betreuungDokumenttypAbgleich', true);
            $this->configWriter->save();
            $this->log->info("Betreuung: Dokumenttyp bei $anzahl Dokumenten aus paperless übernommen.");
        } catch (Throwable $e) {
            $this->log->warning('Betreuung: Dokumenttypen nicht mit paperless abgeglichen: ' . $e->getMessage());
        }
    }
}
