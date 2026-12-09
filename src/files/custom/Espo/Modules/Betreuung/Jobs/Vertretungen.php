<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Jobs;

use Espo\Core\Job\JobDataLess;
use Espo\Modules\Betreuung\Tools\Vertretung\Vertretungen as Tool;

/** Nachts (Plan 14d): Vertretungen am ersten Tag beginnen, nach dem letzten Tag beenden. */
class Vertretungen implements JobDataLess
{
    public function __construct(private Tool $vertretungen) {}

    public function run(): void
    {
        $this->vertretungen->abgleichen();
    }
}
