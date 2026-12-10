<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\InjectableFactory;
use Espo\Core\Utils\Log;
use Espo\Modules\Betreuung\Tools\Adressbuch\EigeneNamen;
use Espo\Modules\Betreuung\Tools\Adressbuch\Organisation;
use Espo\Modules\Betreuung\Tools\Paperless\TagSync;
use Espo\ORM\EntityManager;
use Throwable;

/**
 * Bestand im Adressbuch: Organisationseinheiten tragen die Organisation im Namen („Einheit (Organisation)“); Personen,
 * die wie das Büro heißen, erkennt paperless nur über das Aktenzeichen.
 */
class BestandAdressbuch implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
        private InjectableFactory $factory,
        private Log $log,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $em = $this->entityManager;

        // Organisationseinheiten: Organisation im Namen („Einheit (Organisation)“)
        $organisation = $this->factory->create(Organisation::class);

        foreach ($em->getRDBRepository('Account')->where(['uebergeordnetId!=' => null])->find() as $einheit) {
            $org = $em->getEntityById('Account', $einheit->get('uebergeordnetId'));
            $soll = $org ? $organisation->einheitMitOrganisation((string) $einheit->get('name'), (string) $org->get('name')) : null;

            if ($soll && $soll !== $einheit->get('name')) {
                $einheit->set('name', $soll);
                $em->saveEntity($einheit);
            }
        }

        // Personen, die wie das Büro heißen: paperless erkennt sie nur über das Aktenzeichen
        try {
            $this->factory->create(TagSync::class)->fuerNamen($this->factory->create(EigeneNamen::class)->namen());
        } catch (Throwable $e) {
            $this->log->warning('Betreuung: Personen-Tags nicht abgeglichen: ' . $e->getMessage());
        }
    }
}
