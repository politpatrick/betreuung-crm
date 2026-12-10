<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Paperless;

use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Entities\User;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Abgleich mit paperless für Admins: Tags aller betreuten Personen und Korrespondenten des Adressbuchs.
 */
class Abgleich
{
    public function __construct(
        private EntityManager $entityManager,
        private User $user,
        private TagSync $tagSync,
        private KorrespondentSync $korrespondenten,
    ) {}

    /**
     * Create/refresh paperless tags for all betreute Personen (admin).
     *
     * @throws Forbidden
     * @throws Error
     */
    public function alles(): stdClass
    {
        if (!$this->user->isAdmin()) {
            throw new Forbidden();
        }

        $count = 0;
        $errors = [];

        $collection = $this->entityManager->getRDBRepository('Betreuter')->find();

        foreach ($collection as $betreuter) {
            try {
                $this->tagSync->sync($betreuter);
                $count++;
            } catch (Error $e) {
                $errors[] = $betreuter->get('name') . ': ' . $e->getMessage();
            }
        }

        $adressbuch = $this->korrespondenten->abgleichen();

        return (object) ['count' => $count, 'errors' => array_merge($errors, $adressbuch['fehler']), 'adressbuch' => $adressbuch];
    }
}
