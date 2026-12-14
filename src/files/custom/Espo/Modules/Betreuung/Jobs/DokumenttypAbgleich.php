<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Jobs;

use Espo\Core\Job\JobDataLess;
use Espo\Modules\Betreuung\Tools\Paperless\DokumenttypAbgleich as Abgleich;

/**
 * Geplanter Job „Betreuung: Dokumenttypen mit paperless abgleichen“ (nachts) – Sicherheitsnetz, falls ein Webhook
 * verloren ging, und für umbenannte Typen.
 */
class DokumenttypAbgleich implements JobDataLess
{
    public function __construct(private Abgleich $abgleich) {}

    public function run(): void
    {
        $this->abgleich->abgleichen();
    }
}
