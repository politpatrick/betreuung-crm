<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Finanzen;

use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Wem gehört eine IBAN? (Plan 28) Konto einer betreuten Person (IBAN am Vermögensposten), sonst eine Institution oder
 * ein Kontakt (Feld „IBANs“). Nur eindeutige Treffer; bei mehreren bleibt die Gegenseite offen.
 */
class IbanZuordnung
{
    public function __construct(private EntityManager $entityManager) {}

    /** @return ?array{typ: string, id: string, name: string} */
    public function finde(?string $iban): ?array
    {
        $iban = Iban::kompakt($iban);

        if ($iban === '') {
            return null;
        }

        $personen = array_values(array_unique(array_filter(array_map(fn ($k) => (string) $k->get('betreuterId'), iterator_to_array(
            $this->entityManager->getRDBRepository('BetreuungVermoegen')->select(['id', 'betreuterId'])->where(['iban' => $iban])->find())))));

        if (count($personen) === 1) {
            $p = $this->entityManager->getEntityById('Betreuter', $personen[0]);

            return $p ? ['typ' => 'Betreuter', 'id' => $p->getId(), 'name' => (string) $p->get('name')] : null;
        }

        $treffer = [];

        foreach (['Account', 'Contact'] as $typ) {
            foreach ($this->entityManager->getRDBRepository($typ)->select(['id', 'name', 'ibans'])->where(['ibans*' => '%"' . $iban . '"%'])->find() as $e) {
                in_array($iban, (array) $e->get('ibans'), true) && $treffer[] = ['typ' => $typ, 'id' => $e->getId(), 'name' => (string) $e->get('name')];
            }
        }

        return count($treffer) === 1 ? $treffer[0] : null;
    }

    /**
     * Unbekannte IBAN an eine Institution oder einen Kontakt hängen; Buchungen mit dieser IBAN ohne Gegenseite bekommen sie.
     *
     * @return int Zahl der zugeordneten Buchungen
     * @throws \Espo\Core\Exceptions\BadRequest ungültige IBAN
     */
    public function zuordnen(string $iban, Entity $eintrag): int
    {
        [$kompakt] = Iban::liste([$iban]);
        $eintrag->set('ibans', Iban::liste([...(array) ($eintrag->get('ibans') ?? []), $kompakt]));
        $this->entityManager->saveEntity($eintrag);
        $n = 0;

        foreach ($this->entityManager->getRDBRepository('BetreuungBuchung')->where(['partnerId' => null])->find() as $b) {
            if (Iban::kompakt((string) $b->get('iban')) === $kompakt) {
                $this->entityManager->saveEntity($b->set(['partnerType' => $eintrag->getEntityType(), 'partnerId' => $eintrag->getId()]));
                $n++;
            }
        }

        return $n;
    }
}
