<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Jobs;

use Espo\Core\Job\JobDataLess;
use Espo\Modules\Betreuung\Tools\Email\Archiv;

/** Alle 5 Minuten (Plan 12): E-Mails der Akten als EML nach paperless, Anhänge eingehender Mails in den Posteingang. */
class EmailArchiv implements JobDataLess
{
    public function __construct(private Archiv $archiv) {}

    public function run(): void
    {
        $this->archiv->abarbeiten();
    }
}
