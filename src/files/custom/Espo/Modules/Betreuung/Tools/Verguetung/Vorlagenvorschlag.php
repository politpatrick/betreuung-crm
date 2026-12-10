<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Verguetung;

use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Neuer Vorgang „Rechtliche Betreuung“ ohne Abrechnungsvorlage: Vorlage für Berufsbetreuer mit der Vergütungsstufe der
 * zuständigen Betreuerin (Eingruppierung an ihrer Registrierung, § 8 VBVG), die neueste aktive. Nur ein Vorschlag –
 * eine gewählte Vorlage bleibt, bestehende Vorgänge und Abrechnungen ändern sich nicht.
 */
class Vorlagenvorschlag
{
    public function __construct(private EntityManager $entityManager) {}

    public function fuerNeuenVorgang(Entity $case): void
    {
        if ($case->get('vorgangsart') !== AbrechnungService::VORGANGSART || $case->get('abrechnungsvorlageId')) {
            return;
        }

        $betreuerin = $case->get('assignedUserId') ?: ($case->get('betreuterId')
            ? $this->entityManager->getEntityById('Betreuter', (string) $case->get('betreuterId'))?->get('assignedUserId') : null);
        $stufe = $betreuerin ? $this->entityManager->getRDBRepository('BetreuungRegistrierung')
            ->where(['betreuerId' => $betreuerin, 'vbvgEinstufung' => ['1', '2']])->order('registriertAm', 'DESC')->findOne()
            ?->get('vbvgEinstufung') : null;

        if (!$stufe) {
            return;
        }

        $vorlage = $this->entityManager->getRDBRepository(AbrechnungService::VORLAGE)
            ->where(['art' => 'Berufsbetreuer', 'verguetungsstufe' => $stufe, 'aktiv' => true])
            ->order('gueltigAb', 'DESC')->order('name')->findOne();

        $vorlage && $case->set(['abrechnungsvorlageId' => $vorlage->getId(), 'abrechnungsvorlageName' => $vorlage->get('name')]);
    }
}
