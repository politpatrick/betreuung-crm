<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

/**
 * Ein Schritt der Installation bzw. jedes Upgrades (Plan 18). Jeder Schritt muss wiederholt laufen können: er legt nur
 * an, was fehlt, und überschreibt nichts, was jemand von Hand geändert hat. Die Reihenfolge steht in AfterInstall.
 */
interface Schritt
{
    /** @param string $dateien Verzeichnis der mitgelieferten Dateien (Word-Vorlagen, PDF-Vorlage, Prüfsummen) */
    public function ausfuehren(string $dateien): void;
}
