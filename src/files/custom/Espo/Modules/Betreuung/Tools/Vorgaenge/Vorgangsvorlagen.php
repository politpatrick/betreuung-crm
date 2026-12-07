<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Vorgaenge;

use Espo\Core\Utils\Metadata;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\Core\ORM\Repository\Option\SaveOption;

/**
 * Vorgangsvorlagen (ADR 0011): Vorgang aus Vorlage mit Vorgangsart, Institution/Kontakten aus der zuständigen Rolle in
 * der Akte, Beschreibung mit Platzhaltern aus der Akte (wie Briefvorlagen), Aufgaben mit Fristen und Stammblatt-Zeile.
 * Rückfluss: Wird ein Vorgang mit Ergebnis abgeschlossen, wird das Ergebnis neuer Stand seiner Stammblatt-Zeile
 * (Dokumente des Vorgangs als Nachweis), einmal je Vorgang. Mitgelieferte Vorlagen: metadata/app/betreuungVorgangsvorlagen.
 */
class Vorgangsvorlagen
{
    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private BriefService $briefService,
        private Beteiligte $beteiligte,
        private User $user,
    ) {}

    /**
     * @return list<array<string, string>>
     */
    public function katalog(): array
    {
        return array_values((array) $this->metadata->get(['app', 'betreuungVorgangsvorlagen', 'vorlagen']));
    }

    /**
     * „Name | Aufgabenart | Tage“ je Zeile; leere Zeilen fallen weg, fehlende Tage = 0.
     *
     * @return list<array{name: string, fristart: string, tage: int}>
     */
    public function aufgabenZeilen(string $text): array
    {
        $zeilen = [];

        foreach (preg_split('/\R/', $text) ?: [] as $zeile) {
            $teile = array_map('trim', explode('|', $zeile));

            if ($teile[0] === '') {
                continue;
            }

            $zeilen[] = ['name' => $teile[0], 'fristart' => $teile[1] ?? '', 'tage' => (int) ($teile[2] ?? 0)];
        }

        return $zeilen;
    }

    public function anlegen(Entity $person, Entity $vorlage): Entity
    {
        $werte = $this->briefService->platzhalter((object) ['betreuterId' => $person->getId(),
            'absender' => 'User:' . $this->user->getId(), 'empfaenger' => 'Betreuter:' . $person->getId()]);
        $rolle = (string) $vorlage->get('rolle');
        $zustaendig = $rolle === '' ? [] : array_filter($this->beteiligte->liste($person->getId()), fn ($z) => $z['aktiv'] && $z['rolle'] === $rolle);
        $account = array_values(array_filter($zustaendig, fn ($z) => $z['typ'] === 'Account'))[0] ?? null;
        $zuweisung = ['assignedUserId' => $person->get('assignedUserId'), 'teamsIds' => $person->getLinkMultipleIdList('teams')];

        $case = $this->entityManager->createEntity('Case', [
            'name' => $vorlage->get('name'),
            'vorgangsart' => $vorlage->get('vorgangsart'),
            'status' => 'Offen',
            'betreuterId' => $person->getId(),
            'accountId' => $account['id'] ?? null,
            'contactsIds' => array_values(array_column(array_filter($zustaendig, fn ($z) => $z['typ'] === 'Contact'), 'id')),
            'description' => $this->fuellen((string) $vorlage->get('beschreibung'), $werte),
            'vorlageId' => $vorlage->getId(),
            'stammblattBereich' => $vorlage->get('stammblattBereich'),
            'stammblattMerkmal' => $vorlage->get('stammblattMerkmal'),
        ] + $zuweisung);

        $arten = (array) $this->metadata->get(['entityDefs', 'Task', 'fields', 'fristart', 'options']);

        foreach ($this->aufgabenZeilen((string) $vorlage->get('aufgaben')) as $a) {
            $this->entityManager->createEntity('Task', [
                'name' => $a['name'],
                'fristart' => in_array($a['fristart'], $arten, true) ? $a['fristart'] : null,
                'status' => 'Not Started',
                'dateEndDate' => date('Y-m-d', strtotime('+' . $a['tage'] . ' days')),
                'parentType' => 'Case',
                'parentId' => $case->getId(),
                'betreuterId' => $person->getId(),
            ] + $zuweisung);
        }

        return $case;
    }

    /** Nach dem Speichern eines Vorgangs: Ergebnis beim Abschluss als neuen Stand ins Stammblatt übernehmen. */
    public function rueckfluss(Entity $case): void
    {
        $ergebnis = trim((string) $case->get('ergebnis'));

        if ($case->get('status') !== 'Abgeschlossen' || $ergebnis === '' || !$case->get('stammblattBereich')
            || !$case->get('stammblattMerkmal') || !$case->get('ergebnisUebernehmen') || $case->get('ergebnisUebernommen')
            || !$case->get('betreuterId')) {
            return;
        }

        $ab = $case->get('ergebnisAb') ?: date('Y-m-d');
        $bisher = $this->entityManager->getRDBRepository('BetreuungMerkmal')
            ->where(['betreuterId' => $case->get('betreuterId'), 'bereich' => $case->get('stammblattBereich'),
                'merkmal' => $case->get('stammblattMerkmal'),
                'OR' => [['gueltigAb' => null], ['gueltigAb<=' => $ab]],
                'AND' => [['OR' => [['gueltigBis' => null], ['gueltigBis>=' => $ab]]]]])
            ->order('gueltigAb', 'DESC')
            ->findOne();
        $dokumente = array_map(fn ($d) => $d->getId(), iterator_to_array(
            $this->entityManager->getRDBRepository('Case')->getRelation($case, 'dokumente')->find()));

        $this->entityManager->createEntity('BetreuungMerkmal', [
            'betreuterId' => $case->get('betreuterId'),
            'bereich' => $case->get('stammblattBereich'),
            'merkmal' => $case->get('stammblattMerkmal'),
            'istStand' => $ergebnis,
            'ressourcen' => $bisher?->get('ressourcen'),
            'wunsch' => $bisher?->get('wunsch'),
            'ziel' => $bisher?->get('ziel'),
            'quelle' => array_values(array_unique([...(array) $bisher?->get('quelle'), ...($dokumente ? ['D'] : [])])),
            'status' => 'bestätigt',
            'gueltigAb' => $ab,
            'vorgaengerId' => $bisher?->getId(),
            'nachweiseIds' => $dokumente,
        ]);

        $case->set('ergebnisUebernommen', true);
        $this->entityManager->saveEntity($case, [SaveOption::SKIP_HOOKS => true, SaveOption::SILENT => true]);
    }

    /**
     * Platzhalter {{…}} in einem Text durch Werte ersetzen; leere Werte werden „–“, unbekannte und Listen leer.
     *
     * @param array<string, mixed> $werte
     */
    private function fuellen(string $text, array $werte): string
    {
        return trim((string) preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}/u',
            // leere Werte als „–“: so sieht man im Vorgang, was in der Akte noch fehlt
            fn ($m) => !array_key_exists($m[1], $werte) || is_array($werte[$m[1]]) ? ''
                : (trim((string) $werte[$m[1]]) === '' ? '–' : (string) $werte[$m[1]]), $text));
    }
}
