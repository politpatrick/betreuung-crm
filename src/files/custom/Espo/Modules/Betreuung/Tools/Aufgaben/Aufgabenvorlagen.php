<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Aufgaben;

use Espo\Core\Utils\Metadata;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\Core\ORM\Repository\Option\SaveOption;

/**
 * Aufgabenvorlagen (ADR 0001, 0011): eine Vorlage legt **Aufgaben** an – in einem bestehenden Vorgang (Thema der Akte),
 * nie einen Vorgang je Verfahren. Vorgeschlagen wird ein offener Vorgang der Person mit passender Vorgangsart bzw. Name;
 * ein neuer Themen-Vorgang entsteht nur auf Wunsch, ohne Vorgang hängen die Aufgaben an der Person. Jede Aufgabe trägt
 * die Beteiligten der zuständigen Rolle (Institutionen, Kontakte), die Stammblatt-Zeile und die Vorlage; die erste die
 * Beschreibung mit Platzhaltern aus der Akte. Rückfluss: Wird eine Aufgabe mit Ergebnis erledigt, wird das Ergebnis neuer
 * Stand ihrer Stammblatt-Zeile (Dokumente der Aufgabe als Nachweis), einmal je Aufgabe.
 * Mitgelieferte Vorlagen: metadata/app/betreuungAufgabenvorlagen.
 */
class Aufgabenvorlagen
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
        return array_values((array) $this->metadata->get(['app', 'betreuungAufgabenvorlagen', 'vorlagen']));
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

    /** Offener Vorgang der Person zum Thema der Vorlage: gleicher Name, sonst gleiche Vorgangsart (neuester zuerst). */
    public function vorschlag(Entity $person, Entity $vorlage): ?Entity
    {
        $offen = ['betreuterId' => $person->getId(), 'status!=' => 'Abgeschlossen'];
        $repo = $this->entityManager->getRDBRepository('Case');

        return ($vorlage->get('vorgangName') ? $repo->where($offen + ['name' => $vorlage->get('vorgangName')])->findOne() : null)
            ?? ($vorlage->get('vorgangsart') ? $repo->where($offen + ['vorgangsart' => $vorlage->get('vorgangsart')])
                ->order('createdAt', 'DESC')->findOne() : null);
    }

    /**
     * Aufgaben der Vorlage anlegen – im Vorgang $vorgangId, in einem neuen Themen-Vorgang ($neuerVorgang) oder an der Person.
     *
     * @return list<Entity> die Aufgaben in Reihenfolge der Vorlage
     */
    public function anwenden(Entity $person, Entity $vorlage, ?string $vorgangId, bool $neuerVorgang = false): array
    {
        $werte = $this->briefService->platzhalter((object) ['betreuterId' => $person->getId(),
            'absender' => 'User:' . $this->user->getId(), 'empfaenger' => 'Betreuter:' . $person->getId()]);
        $rolle = (string) $vorlage->get('rolle');
        $zustaendig = $rolle === '' ? [] : array_filter($this->beteiligte->liste($person->getId()), fn ($z) => $z['aktiv'] && $z['rolle'] === $rolle);
        $ids = fn (string $typ) => array_values(array_column(array_filter($zustaendig, fn ($z) => $z['typ'] === $typ), 'id'));
        $zuweisung = ['assignedUserId' => $person->get('assignedUserId'), 'teamsIds' => $person->getLinkMultipleIdList('teams')];
        $vorgang = $vorgangId ? $this->entityManager->getEntityById('Case', $vorgangId) : null;

        if ($vorgang && $vorgang->get('betreuterId') !== $person->getId()) {
            throw new \InvalidArgumentException('Der Vorgang gehört zu einer anderen Person.');
        }

        if (!$vorgang && $neuerVorgang) {
            $vorgang = $this->entityManager->createEntity('Case', [
                'name' => $vorlage->get('vorgangName') ?: ($vorlage->get('vorgangsart') ?: $vorlage->get('name')),
                'vorgangsart' => $vorlage->get('vorgangsart'),
                'status' => 'Offen',
                'betreuterId' => $person->getId(),
                'accountId' => $ids('Account')[0] ?? null,
            ] + $zuweisung);
        }

        $arten = (array) $this->metadata->get(['entityDefs', 'Task', 'fields', 'fristart', 'options']);
        $aufgaben = [];

        foreach ($this->aufgabenZeilen((string) $vorlage->get('aufgaben')) as $i => $a) {
            $aufgaben[] = $this->entityManager->createEntity('Task', [
                'name' => $a['name'],
                'fristart' => in_array($a['fristart'], $arten, true) ? $a['fristart'] : null,
                'status' => 'Not Started',
                'dateEndDate' => date('Y-m-d', strtotime('+' . $a['tage'] . ' days')),
                'parentType' => $vorgang ? 'Case' : 'Betreuter',
                'parentId' => $vorgang ? $vorgang->getId() : $person->getId(),
                'betreuterId' => $person->getId(),
                'description' => $i === 0 ? $this->fuellen((string) $vorlage->get('beschreibung'), $werte) : null,
                'institutionenIds' => $ids('Account'),
                'kontakteIds' => $ids('Contact'),
                'stammblattBereich' => $vorlage->get('stammblattBereich'),
                'stammblattMerkmal' => $vorlage->get('stammblattMerkmal'),
                'vorlageId' => $vorlage->getId(),
            ] + $zuweisung);
        }

        return $aufgaben;
    }

    /** Nach dem Speichern einer Aufgabe: Ergebnis beim Erledigen als neuen Stand ins Stammblatt übernehmen. */
    public function rueckfluss(Entity $aufgabe): void
    {
        $ergebnis = trim((string) $aufgabe->get('ergebnis'));

        if ($aufgabe->get('status') !== 'Completed' || $ergebnis === '' || !$aufgabe->get('stammblattBereich')
            || !$aufgabe->get('stammblattMerkmal') || !$aufgabe->get('ergebnisUebernehmen') || $aufgabe->get('ergebnisUebernommen')
            || !$aufgabe->get('betreuterId')) {
            return;
        }

        $ab = $aufgabe->get('ergebnisAb') ?: date('Y-m-d');
        $bisher = $this->entityManager->getRDBRepository('BetreuungMerkmal')
            ->where(['betreuterId' => $aufgabe->get('betreuterId'), 'bereich' => $aufgabe->get('stammblattBereich'),
                'merkmal' => $aufgabe->get('stammblattMerkmal'),
                'OR' => [['gueltigAb' => null], ['gueltigAb<=' => $ab]],
                'AND' => [['OR' => [['gueltigBis' => null], ['gueltigBis>=' => $ab]]]]])
            ->order('gueltigAb', 'DESC')
            ->findOne();
        $dokumente = array_map(fn ($d) => $d->getId(), iterator_to_array(
            $this->entityManager->getRDBRepository('Task')->getRelation($aufgabe, 'dokumente')->find()));

        $this->entityManager->createEntity('BetreuungMerkmal', [
            'betreuterId' => $aufgabe->get('betreuterId'),
            'bereich' => $aufgabe->get('stammblattBereich'),
            'merkmal' => $aufgabe->get('stammblattMerkmal'),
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

        $aufgabe->set('ergebnisUebernommen', true);
        $this->entityManager->saveEntity($aufgabe, [SaveOption::SKIP_HOOKS => true, SaveOption::SILENT => true]);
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
