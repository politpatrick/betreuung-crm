<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\InjectableFactory;
use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Angaben\Angaben;
use Espo\Modules\Betreuung\Tools\Fristen\Ablauffristen;
use Espo\Modules\Betreuung\Tools\Fristen\Betreuungsende;
use Espo\Modules\Betreuung\Tools\Loeschung\Aufbewahrung;
use Espo\Modules\Betreuung\Tools\Stammblatt\Zeilenbeteiligte;
use Espo\Modules\Betreuung\Tools\Ziele\Ziele;
use Espo\ORM\EntityManager;

/**
 * Bestand mitziehen in den Akten: Beteiligte der Zeilen-Rollen an den Stammblatt-Merkmalen, frühere Freitexte als
 * Angaben (ADR 0013) und als Ziele (ADR 0014), Ablauf-Aufgaben der Themenkarten, „Aufbewahrung bis“ beendeter Akten.
 */
class BestandAkten implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
        private InjectableFactory $factory,
        private Metadata $metadata,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $entityManager = $this->entityManager;

        // Bestand mitziehen: Beteiligte der Zeilen-Rollen auch an den vorhandenen Stammblatt-Merkmalen (Formular = Zeile)
        $zeilen = $this->factory->create(Zeilenbeteiligte::class);
        $personen = array_unique(array_map(fn ($m) => (string) $m->get('betreuterId'), iterator_to_array(
            $entityManager->getRDBRepository('BetreuungMerkmal')->select(['betreuterId'])->find())));

        foreach ($personen as $id) {
            $person = $entityManager->getEntityById('Betreuter', $id);
            $person && $zeilen->abgleichen($person);
        }

        $this->angabenUebernehmen($entityManager);

        // Bestand mitziehen (ADR 0014): Freitext „Ziel/Maßnahme“ der Merkmale als Ziele übernehmen und das alte Feld leeren
        $spalten = array_column($entityManager->getPDO()->query('SHOW COLUMNS FROM betreuung_merkmal')->fetchAll(\PDO::FETCH_ASSOC), 'Field');

        if (in_array('ziel', $spalten, true)) {
            $ziele = $this->factory->create(Ziele::class);
            $pdo = $entityManager->getPDO();

            foreach ($pdo->query("SELECT id, betreuter_id, bereich, merkmal, ziel FROM betreuung_merkmal WHERE deleted = 0 AND TRIM(COALESCE(ziel, '')) <> ''")
                ->fetchAll(\PDO::FETCH_ASSOC) as $z) {
                $ziele->uebernehmen((string) $z['betreuter_id'], (string) $z['bereich'], (string) $z['merkmal'], (string) $z['ziel']);
                $pdo->prepare('UPDATE betreuung_merkmal SET ziel = NULL WHERE id = ?')->execute([$z['id']]);
            }
        }

        // Bestand mitziehen: schon gesetzte „bis“-Felder der Themenkarten bekommen ihre Ablauf-Aufgabe (idempotent)
        $ablauf = $this->factory->create(Ablauffristen::class);

        foreach (array_keys($ablauf->felder()) as $feld) {
            foreach ($entityManager->getRDBRepository('Betreuter')->where([$feld . '!=' => null])->find() as $person) {
                $ablauf->fuerFeld($person, $feld);
            }
        }

        // Bestand mitziehen: „Aufbewahrung bis“ für schon beendete Akten (Plan 14b; von Hand festgelegte bleiben)
        $aufbewahrung = $this->factory->create(Aufbewahrung::class);

        foreach ($entityManager->getRDBRepository('Betreuter')
            ->where(['status' => [...Betreuungsende::STATUS, 'Archiviert']])->find() as $person) {
            $aufbewahrung->aktualisieren($person);
        }
    }

    /**
     * Bestand mitziehen (ADR 0013): frühere Freitextfelder der Person (Diagnosen, Notfall-Diagnosen, Medikamente,
     * Allergien, Hilfsmittel) als Angaben übernehmen, eine je Zeile, und das alte Feld danach leeren – so kommen
     * gelöschte Angaben bei der nächsten Installation nicht wieder. Werte der Aufbewahrungsorte, die nicht in der neuen
     * Auswahlliste stehen, werden dort ergänzt.
     */
    private function angabenUebernehmen(EntityManager $entityManager): void
    {
        $pdo = $entityManager->getPDO();
        $spalten = array_column($pdo->query('SHOW COLUMNS FROM betreuter')->fetchAll(\PDO::FETCH_ASSOC), 'Field');
        $angaben = $this->factory->create(Angaben::class);
        // notfall_diagnosen nach diagnosen: gleiche Diagnosen werden dann nur als notfallrelevant markiert
        $alt = ['diagnosen' => ['diagnose', []], 'notfall_diagnosen' => ['diagnose', ['notfall' => true]],
            'medikamente' => ['medikament', []], 'allergien' => ['allergie', []], 'hilfsmittel' => ['hilfsmittel', []]];

        foreach ($alt as $spalte => [$art, $werte]) {
            if (!in_array($spalte, $spalten, true)) {
                continue;
            }

            foreach ($pdo->query("SELECT id, $spalte AS t FROM betreuter WHERE deleted = 0 AND $spalte IS NOT NULL AND TRIM($spalte) <> ''")
                ->fetchAll(\PDO::FETCH_ASSOC) as $z) {
                $angaben->uebernehmen($z['id'], $art, (string) $z['t'], $werte);
                $pdo->prepare("UPDATE betreuter SET $spalte = NULL WHERE id = ?")->execute([$z['id']]);
            }
        }

        $metadata = $this->metadata;
        $neu = false;

        foreach (['vorsorgevollmachtOrt' => 'vorsorgevollmacht_ort', 'patientenverfuegungOrt' => 'patientenverfuegung_ort',
            'testamentOrt' => 'testament_ort'] as $feld => $spalte) {
            $optionen = (array) $metadata->get(['entityDefs', 'Betreuter', 'fields', $feld, 'options']);
            $fehlend = array_diff(array_map('strval', $pdo->query("SELECT DISTINCT $spalte FROM betreuter WHERE deleted = 0 AND $spalte <> ''")
                ->fetchAll(\PDO::FETCH_COLUMN)), $optionen);

            if ($fehlend) {
                $metadata->set('entityDefs', 'Betreuter', ['fields' => [$feld => ['options' => [...$optionen, ...array_values($fehlend)]]]]);
                $neu = true;
            }
        }

        $neu && $metadata->save();
    }
}
