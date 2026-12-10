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
use Espo\Entities\Email;
use Espo\Modules\Betreuung\Tools\Email\Eingangsweg;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\ORM\EntityManager;
use Throwable;

/**
 * Dokumenttyp der schon abgelegten Mails (Plan 30) einmal nachtragen, sofern paperless erreichbar ist; sonst beim
 * nächsten Update erneut versuchen.
 */
class Dokumenttypen implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
        private Client $client,
        private Eingangsweg $eingangsweg,
        private Config $config,
        private ConfigWriter $configWriter,
        private Log $log,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        if ($this->config->get('betreuungMailDokumenttypen') || !$this->client->isEnabled()) {
            return;
        }

        try {
            foreach ($this->entityManager->getRDBRepository('Email')->where(['paperlessId!=' => null])->find() as $email) {
                /** @var Email $email */
                $this->client->json('PATCH', 'documents/' . (int) $email->get('paperlessId') . '/', [],
                    ['document_type' => $this->client->dokumenttypId($this->eingangsweg->fuer($email), true)]);
            }

            $this->configWriter->set('betreuungMailDokumenttypen', true);
            $this->configWriter->save();
        } catch (Throwable $e) {
            $this->log->warning('Betreuung: Dokumenttyp abgelegter Mails nicht nachgetragen: ' . $e->getMessage());
        }
    }
}
