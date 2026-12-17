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
 * Hat jemand die Auswahllisten ergänzt (eigene Liste unter custom/), fehlen dort neue Werte der Erweiterung. Diese
 * werden ergänzt, Reihenfolge und eigene Werte bleiben; umbenannte Werte werden auch in den Daten umgestellt.
 */
class Auswahllisten implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private InjectableFactory $factory,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $metadata = $this->metadata;
        $changed = false;

        $em = $this->entityManager;
        $neu = [
            ['Case', 'vorgangsart', 'Rechtliche Betreuung'],
            ['Account', 'institutionsart', 'Familienkasse'],
            ['Account', 'institutionsart', 'Agentur für Arbeit'],
            ['Task', 'fristart', 'Vergütungsantrag'],
            ['Task', 'fristart', 'Zahlungseingang prüfen'],
            ['Task', 'fristart', 'Überprüfung Einwilligungsvorbehalt'],
            ['Task', 'fristart', 'Ende vorläufige Bestellung'],
            ['Task', 'fristart', 'Betreuungsende'],
            ['Task', 'fristart', 'Meldung an die Stammbehörde'],
            ['Meeting', 'kontaktart', 'Telefonat'],
            ['Meeting', 'kontaktart', 'Begleitung'],
            ['Meeting', 'kontaktart', 'Fallkonferenz/Hilfeplangespräch'],
            ['Meeting', 'kontaktart', 'Aktennotiz'],
        ];

        foreach (['Antrag', 'Widerspruch', 'Klage', 'Genehmigung beantragen', 'Schriftverkehr'] as $art) {
            $neu[] = ['Task', 'fristart', $art];
        }

        // Eigene Auswahllisten (custom) – einmal lesen, alle Änderungen darauf anwenden, einmal schreiben.
        // (getCustom() sieht set() erst nach save(); mehrere set() hintereinander überschrieben sich sonst.)
        $listen = [];
        $liste = function (string $scope, string $field) use (&$listen, $metadata): ?array {
            $key = "$scope.$field";

            if (!array_key_exists($key, $listen)) {
                $o = $metadata->getCustom('entityDefs', $scope)?->fields?->$field?->options ?? null;
                $listen[$key] = is_array($o) ? $o : null;
            }

            return $listen[$key];
        };
        $setze = function (string $scope, string $field, array $options) use (&$listen): void {
            $listen["$scope.$field"] = array_values($options);
        };

        // Aufgabenart „Genehmigung Betreuungsgericht“ heißt seit 1.9 „Genehmigung beantragen“ (Glossar: Genehmigung)
        if (($arten = $liste('Task', 'fristart')) !== null) {
            $setze('Task', 'fristart', array_unique(array_map(
                fn ($o) => $o === 'Genehmigung Betreuungsgericht' ? 'Genehmigung beantragen' : $o, $arten)));
        }

        $em->getPDO()->exec("UPDATE task SET fristart = 'Genehmigung beantragen' WHERE fristart = 'Genehmigung Betreuungsgericht'");

        foreach ($neu as [$scope, $field, $value]) {
            $options = $liste($scope, $field);

            if ($options === null || in_array($value, $options, true)) {
                continue;
            }

            $pos = array_search('Sonstiges', $options, true);
            array_splice($options, $field === 'vorgangsart' ? 1 : ($pos === false ? count($options) : $pos), 0, [$value]);
            $setze($scope, $field, $options);
        }

        // Vorgänge sind Themen (Aktenregister): Arbeitsschritte aus der eigenen Liste der Vorgangsarten,
        // sofern kein Vorgang sie nutzt – sie sind jetzt Aufgabenarten.
        if (($vorgangsarten = $liste('Case', 'vorgangsart')) !== null) {
            $setze('Case', 'vorgangsart', array_filter($vorgangsarten, fn ($o) =>
                !in_array($o, ['Antrag', 'Widerspruch', 'Klage', 'Genehmigung Betreuungsgericht', 'Genehmigung beantragen', 'Schriftverkehr'], true)
                || $em->getRDBRepository('Case')->where(['vorgangsart' => $o])->count() > 0));
        }

        foreach ($listen as $key => $options) {
            [$scope, $field] = explode('.', $key);
            $vorher = $metadata->getCustom('entityDefs', $scope)?->fields?->$field?->options ?? null;

            if ($options !== null && $options !== $vorher) {
                $metadata->set('entityDefs', $scope, ['fields' => [$field => ['options' => $options]]]);
                $changed = true;
            }
        }

        if ($changed) {
            $metadata->save();
            $this->factory->create(DataManager::class)->clearCache();
        }
    }
}
