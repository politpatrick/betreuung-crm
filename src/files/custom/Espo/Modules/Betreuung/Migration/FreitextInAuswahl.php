<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\DataManager;
use Espo\Core\InjectableFactory;
use Espo\Core\Utils\Metadata;
use Espo\ORM\EntityManager;

/**
 * Felder, die von Freitext zu einer erweiterbaren Auswahl wurden (1.46.4: Religion, Staatsangehörigkeit): Werte, die
 * schon in Akten stehen, aber nicht in der Liste, werden als Auswahlwerte ergänzt – nichts geht verloren.
 */
class FreitextInAuswahl implements Schritt
{
    private const FELDER = [
        ['Betreuter', 'religion'],
        ['Betreuter', 'staatsangehoerigkeit'],
    ];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private InjectableFactory $factory,
    ) {}

    /**
     * Werte aus den Akten, die (ohne Leerzeichen am Rand) noch nicht in der Liste stehen, in der ersten Schreibweise.
     *
     * @param list<string> $werte
     * @param list<string> $optionen
     * @return list<string>
     */
    public static function fehlend(array $werte, array $optionen): array
    {
        return array_values(array_unique(array_diff(array_filter(array_map('trim', $werte), fn ($w) => $w !== ''), $optionen)));
    }

    public function ausfuehren(string $dateien): void
    {
        $geaendert = false;

        foreach (self::FELDER as [$scope, $feld]) {
            $optionen = $this->metadata->get(['entityDefs', $scope, 'fields', $feld, 'options']) ?? [];
            $werte = array_map(fn ($e) => (string) $e->get($feld),
                iterator_to_array($this->entityManager->getRDBRepository($scope)->select([$feld])->group($feld)->find()));
            $fehlend = self::fehlend($werte, $optionen);

            if ($fehlend) {
                $this->metadata->set('entityDefs', $scope, ['fields' => [$feld => ['options' => [...$optionen, ...$fehlend]]]]);
                $geaendert = true;
            }
        }

        if ($geaendert) {
            $this->metadata->save();
            $this->factory->create(DataManager::class)->clearCache();
        }
    }
}
