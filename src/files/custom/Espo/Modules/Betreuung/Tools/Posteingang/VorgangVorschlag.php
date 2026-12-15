<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Posteingang;

use Espo\Modules\Betreuung\Tools\Adressbuch\Organisation;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Welcher Vorgang passt zu Post eines Absenders für eine Person? Genutzt vom Posteingang (Vorschlag ★) und vom
 * Fristen-Webhook (Widerspruchsfrist gleich am passenden Vorgang). Reihenfolge:
 *  1. Vorgang, dem zuletzt Post von diesem Absender (oder seiner Organisation) für die Person zugeordnet wurde,
 *  2. offener Vorgang der Person mit dieser Organisation bzw. – bei Privatpersonen – diesem Kontakt,
 *  3. offener Vorgang, in dem der Ansprechpartner Kontakt ist.
 * Rechte prüft der Aufrufer.
 */
class VorgangVorschlag
{
    public function __construct(
        private EntityManager $entityManager,
        private Organisation $organisation,
    ) {}

    /**
     * @return ?array{case: Entity, grund: string}
     */
    public function vorschlag(Entity $person, Entity $absender, ?string $ansprechpartnerId = null): ?array
    {
        $org = $this->organisation->organisationVon($absender);
        $familie = $org ? $this->organisation->familie($org) : [];
        $offen = ['betreuterId' => $person->getId(), 'status!=' => 'Abgeschlossen'];
        $treffer = fn (?Entity $case, string $grund) => $case ? ['case' => $case, 'grund' => $grund] : null;

        $dokument = $this->entityManager->getRDBRepository('Document')
            ->distinct()
            ->join('betreute')
            ->where([
                'betreute.id' => $person->getId(),
                'vorgangId!=' => null,
                'absenderType' => $absender->getEntityType(),
                'absenderId' => $absender->getEntityType() === 'Account' && $familie ? $familie : [$absender->getId()],
            ])
            ->order('createdAt', 'DESC')
            ->findOne();

        if ($dokument && ($t = $treffer($this->entityManager->getEntityById('Case', $dokument->get('vorgangId')), 'zuletzt Post von diesem Absender'))) {
            return $t;
        }

        $case = $familie
            ? $this->entityManager->getRDBRepository('Case')->where($offen + ['accountId' => $familie])->order('createdAt', 'DESC')->findOne()
            : $this->entityManager->getRDBRepository('Case')->distinct()->join('contacts')
                ->where($offen + ['contacts.id' => $absender->getId()])->order('createdAt', 'DESC')->findOne();

        if ($t = $treffer($case, $familie ? 'Vorgang mit dieser Institution' : 'Vorgang mit dieser Person')) {
            return $t;
        }

        if ($ansprechpartnerId) {
            return $treffer($this->entityManager->getRDBRepository('Case')->distinct()->join('contacts')
                ->where($offen + ['contacts.id' => $ansprechpartnerId])->order('createdAt', 'DESC')->findOne(), 'Vorgang mit diesem Ansprechpartner');
        }

        return null;
    }
}
