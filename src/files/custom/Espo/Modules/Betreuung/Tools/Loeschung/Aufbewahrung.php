<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Loeschung;

use Espo\Core\ORM\Repository\Option\SaveOption;
use Espo\Modules\Betreuung\Tools\Fristen\Betreuungsende;
use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * „Aufbewahrung bis“ einer beendeten Akte (Plan 14b, ADR 0018): Ende des Jahres, in dem die Betreuung endete, plus 10
 * Jahre (§ 199 Abs. 3, 4 BGB), plus 30 Jahre, wenn die Akte Genehmigungen zu Freiheit oder Gesundheit enthält (§ 199
 * Abs. 2 BGB); nie vor dem Ende der Aufbewahrung der letzten Vergütungsabrechnung (Buchungsbeleg, § 147 Abs. 3, 4 AO).
 * Das Ende kommt vom Vorgang „Rechtliche Betreuung“, sonst vom Sterbedatum; ist keines bekannt, zählt der Tag, an dem die
 * Frist zum ersten Mal berechnet wird. Eine von Hand geänderte Frist bleibt, bis die Akte wieder aktiv wird.
 */
class Aufbewahrung
{
    public const FRISTART = 'Löschung';
    /** Speicheroption: Wert kommt aus der Berechnung, nicht von Hand */
    public const OPTION = 'betreuungAufbewahrung';
    private const JAHRE = 10;
    private const JAHRE_FREIHEIT_GESUNDHEIT = 30;
    private const JAHRE_STEUER = 8;
    private const FREIHEIT_GESUNDHEIT = ['Unterbringung (§ 1831 Abs. 1 BGB)', 'Freiheitsentziehende Maßnahme (§ 1831 Abs. 4 BGB)',
        'Ärztliche Zwangsmaßnahme (§ 1832 BGB)', 'Gefährliche ärztliche Maßnahme (§ 1829 BGB)'];

    public function __construct(private EntityManager $entityManager) {}

    /** Datum (Y-m-d) oder null, solange die Betreuung läuft. */
    public function berechnen(Entity $person): ?string
    {
        if (!Betreuungsende::beendet($person->get('status'))) {
            return null;
        }

        $ende = $this->ende($person);

        if ($ende === null && $person->get('aufbewahrungBis')) {
            return $person->get('aufbewahrungBis');
        }

        $ende ??= date('Y-m-d');

        $id = $person->getId();
        $lang = $id && $this->entityManager->getRDBRepository('BetreuungGenehmigung')
            ->where(['betreuterId' => $id, 'art' => self::FREIHEIT_GESUNDHEIT])->findOne();
        $jahr = (int) substr($ende, 0, 4) + ($lang ? self::JAHRE_FREIHEIT_GESUNDHEIT : self::JAHRE);

        foreach ($id ? $this->entityManager->getRDBRepository('BetreuungAbrechnung')->where(['betreuterId' => $id])->find() : [] as $a) {
            foreach (['zeitraumBis', 'antragAm', 'festgesetztAm', 'bezahltAm'] as $feld) {
                $a->get($feld) && $jahr = max($jahr, (int) substr($a->get($feld), 0, 4) + self::JAHRE_STEUER);
            }
        }

        return $jahr . '-12-31';
    }

    /** Frist neu setzen (nicht bei von Hand festgelegter, solange die Akte beendet ist). */
    public function aktualisieren(Entity $person): void
    {
        $beendet = Betreuungsende::beendet($person->get('status'));

        if ($beendet && $person->get('aufbewahrungVonHand')) {
            return;
        }

        $bis = $beendet ? $this->berechnen($person) : null;

        if ($bis === $person->get('aufbewahrungBis') && ($beendet || !$person->get('aufbewahrungVonHand'))) {
            return;
        }

        $person->set(['aufbewahrungBis' => $bis, 'aufbewahrungVonHand' => false]);
        $this->entityManager->saveEntity($person, [SaveOption::SKIP_HOOKS => true, SaveOption::SILENT => true, self::OPTION => true]);
    }

    private function ende(Entity $person): ?string
    {
        $rb = $person->getId() ? $this->entityManager->getRDBRepository('Case')
            ->where(['betreuterId' => $person->getId(), 'vorgangsart' => AbrechnungService::VORGANGSART])
            ->order('betreuungEnde', 'DESC')->findOne() : null;

        return $rb?->get('betreuungEnde') ?: ($person->get('status') === 'Verstorben' ? $person->get('sterbedatum') : null) ?: null;
    }
}
