<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Stammblatt;

use Espo\Core\Utils\Language;
use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Angaben\Angaben;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Brief\Feldwerte;
use Espo\Modules\Betreuung\Tools\Vorgaenge\Themen;
use Espo\Modules\Betreuung\Tools\Ziele\Ziele;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Stammblatt-Merkmale (ADR 0010, Verlauf ADR 0011): je Bereich (B2–B5, B10, B11) die Katalogzeilen aus metadata/app/betreuungStammblatt
 * mit den erfassten Einträgen der Person (Ist-Stand, Ressourcen, Wunsch, Ziel, Quelle, Status); unerfasste
 * Katalogzeilen bleiben leer, eigene Merkmale kommen dazu. Zeilen mit Rollen (Katalog: rollen) zeigen die Beteiligten
 * der Person in diesen Rollen („Rolle (Zusatz): Name“). Bereiche mit „darstellung: karten“ (ADR 0013) zeigen je Zeile
 * außerdem Felder der Person und Listen von Angaben (Katalog: angaben). Platzhalter je Bereich als Tabellenliste und
 * Kurzfassung.
 */
class Stammblatt
{
    private const STATUS = ['bestätigt' => '✓', 'offen' => '?', 'nicht erforderlich' => 'nicht erforderlich'];

    /** @var ?array<string, array<string, list<string>>> */
    private ?array $eigene = null;

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Beteiligte $beteiligte,
        private Themen $themen,
        private Angaben $angaben,
        private Ziele $ziele,
        private Feldwerte $feldwerte,
        private Language $language,
    ) {}

    /**
     * @return list<array{name: string, label: string, merkmale: list<string>, rollen?: array<string, list<string>>,
     *     darstellung?: string, angaben?: array<string, array{felder?: list<string>, listen?: list<string>}>}>
     */
    public function bereiche(): array
    {
        $bereiche = array_values((array) $this->metadata->get(['app', 'betreuungStammblatt', 'bereiche']));
        $eigene = $this->eigeneFelder();

        // Eigene Felder (Vorlagen → Eigene Felder) in ihrer Zeile hinter die mitgelieferten – damit kennen Karte,
        // Gespräch, Aktenauszug, Vorgang und Stammblatt sie, ohne eigene Liste
        foreach ($bereiche as &$b) {
            foreach ($eigene[$b['name']] ?? [] as $merkmal => $felder) {
                in_array($merkmal, $b['merkmale'], true) || $b['merkmale'][] = $merkmal;
                $vorhanden = $b['angaben'][$merkmal]['felder'] ?? [];
                $b['angaben'][$merkmal]['felder'] = array_values(array_unique([...$vorhanden, ...$felder]));
            }
        }

        return $bereiche;
    }

    /**
     * Aktive eigene Felder, die es an der Person (noch) gibt.
     *
     * @return array<string, array<string, list<string>>> bereich → merkmal → Feldnamen
     */
    public function eigeneFelder(): array
    {
        if ($this->eigene !== null) {
            return $this->eigene;
        }

        $this->eigene = [];

        if (!$this->metadata->get(['scopes', 'BetreuungFeld', 'entity'])) {
            return $this->eigene;
        }

        foreach ($this->entityManager->getRDBRepository('BetreuungFeld')->where(['aktiv' => true, 'feld!=' => null])
                     ->order('createdAt')->find() as $f) {
            $this->metadata->get(['entityDefs', 'Betreuter', 'fields', (string) $f->get('feld')])
                && $this->eigene[(string) $f->get('bereich')][(string) $f->get('merkmal')][] = (string) $f->get('feld');
        }

        return $this->eigene;
    }

    /**
     * Katalogzeilen des Bereichs mit dem zum Stichtag gültigen Eintrag (gültig ab ≤ Stichtag ≤ gültig bis, sonst leer)
     * und dem übrigen Verlauf, danach eigene Merkmale.
     *
     * @return list<array<string, mixed>>
     */
    public function zeilen(string $personId, string $bereich, ?string $stichtag = null): array
    {
        $stichtag ??= date('Y-m-d');
        $katalog = [];
        $rollenJeMerkmal = [];
        $karten = [];

        foreach ($this->bereiche() as $b) {
            if ($b['name'] === $bereich) {
                $katalog = $b['merkmale'];
                $rollenJeMerkmal = (array) ($b['rollen'] ?? []);
                $karten = (array) ($b['angaben'] ?? []);
            }
        }

        $angaben = $karten ? $this->angaben->liste($personId, $stichtag) : [];
        $zieleJe = $this->ziele->jeZeile($personId);

        $rollen = $this->beteiligte->rollen();
        $alle = array_filter($this->beteiligte->liste($personId, $stichtag), fn ($z) => $z['aktiv']);
        $eintraege = [];

        foreach ($this->entityManager->getRDBRepository('BetreuungMerkmal')
            ->where(['betreuterId' => $personId, 'bereich' => $bereich])->order('createdAt')->find() as $m) {
            $eintraege[(string) $m->get('merkmal')][] = $m;
        }

        // Aufgaben der Zeile: offene nach Fälligkeit, erledigte nur mit Ergebnis und nicht älter als ein Jahr
        $aufgaben = [];

        foreach ($this->entityManager->getRDBRepository('Task')
            ->select(['id', 'name', 'status', 'dateEndDate', 'stammblattMerkmal', 'ergebnis'])
            ->where(['betreuterId' => $personId, 'stammblattBereich' => $bereich,
                'OR' => [['status!=' => ['Completed', 'Canceled']],
                    ['status' => 'Completed', 'ergebnis!=' => null, 'modifiedAt>=' => date('Y-m-d', strtotime('-1 year'))]]])
            ->order('dateEndDate')->find() as $a) {
            $aufgaben[(string) $a->get('stammblattMerkmal')][] = ['id' => $a->getId(), 'name' => (string) $a->get('name'),
                'status' => (string) $a->get('status'), 'faellig' => $a->get('dateEndDate'), 'ergebnis' => (string) $a->get('ergebnis')];
        }

        $vorgaengeJe = $this->themen->vorgaengeDerPerson($personId);

        $zeile = function (string $merkmal) use ($eintraege, $stichtag, $rollen, $rollenJeMerkmal, $alle, $aufgaben, $bereich, $vorgaengeJe,
            $karten, $angaben, $zieleJe) {
            $ziele = $zieleJe[$bereich . '|' . $merkmal] ?? [];
            $themen = $this->themen->fuerZeile($bereich, $merkmal);

            $liste = $eintraege[$merkmal] ?? [];
            // neuester gültiger Eintrag zum Stichtag (ohne „gültig ab“ = schon immer)
            usort($liste, fn ($x, $y) => [(string) $y->get('gueltigAb'), $y->get('createdAt')] <=> [(string) $x->get('gueltigAb'), $x->get('createdAt')]);
            $m = null;

            foreach ($liste as $e) {
                if ((string) $e->get('gueltigAb') <= $stichtag && (!$e->get('gueltigBis') || $e->get('gueltigBis') >= $stichtag)) {
                    $m = $e;
                    break;
                }
            }

            $m?->loadLinkMultipleField('nachweise');
            $m?->loadLinkMultipleField('institutionen');
            $m?->loadLinkMultipleField('kontakte');
            // am Merkmal verknüpfte Institutionen/Kontakte (auch ohne passende Rolle)
            $verknuepft = $m ? [...array_map(fn ($id) => 'Account:' . $id, $m->getLinkMultipleIdList('institutionen')),
                ...array_map(fn ($id) => 'Contact:' . $id, $m->getLinkMultipleIdList('kontakte'))] : [];
            $labels = array_values(array_filter(array_map(fn ($r) => $rollen[$r] ?? null, $rollenJeMerkmal[$merkmal] ?? [])));

            return [
                'id' => $m?->getId(),
                'merkmal' => $merkmal,
                'istStand' => (string) $m?->get('istStand'),
                'ressourcen' => (string) $m?->get('ressourcen'),
                'wunsch' => (string) $m?->get('wunsch'),
                // Ziele der Zeile (ADR 0014); „ziel“ fasst die offenen für Tabelle und Vorlagen zusammen
                'ziele' => $ziele,
                'ziel' => implode('; ', array_column(array_filter($ziele, fn ($x) => in_array($x['stand'], Ziele::OFFEN, true)), 'name')),
                'quelle' => array_values((array) $m?->get('quelle')),
                'status' => (string) $m?->get('status'),
                'seit' => $m?->get('gueltigAb'),
                'bis' => $m?->get('gueltigBis'),
                'nachweise' => $m ? array_map(fn ($id) => ['id' => $id, 'name' => (string) (((array) ($m->get('nachweiseNames') ?? []))[$id] ?? '')],
                    $m->getLinkMultipleIdList('nachweise')) : [],
                'verlauf' => array_values(array_map(fn ($e) => ['id' => $e->getId(), 'istStand' => (string) $e->get('istStand'),
                    'gueltigAb' => $e->get('gueltigAb'), 'gueltigBis' => $e->get('gueltigBis')],
                    array_filter($liste, fn ($e) => $e !== $m))),
                'aufgaben' => $aufgaben[$merkmal] ?? [],
                // Themen-Vorgänge der Person, die diese Zeile abdecken, und die passenden Standardvorgänge
                'vorgaenge' => $this->mitVorgangDesMerkmals(array_merge(...array_map(fn ($sv) => $vorgaengeJe[$sv->getId()] ?? [], $themen) ?: [[]]), $m),
                'standardvorgaenge' => array_map(fn ($sv) => ['id' => $sv->getId(), 'kennung' => (string) $sv->get('kennung'),
                    'name' => (string) $sv->get('name')], $themen),
                'rollen' => $labels,
                'beteiligte' => array_values(array_map(fn ($z) => ['typ' => $z['typ'], 'id' => $z['id'], 'name' => $z['name'],
                    'anzeige' => Beteiligte::anzeige($z)], array_filter($alle, fn ($z) => in_array($z['rolle'], $labels, true)
                        || in_array($z['typ'] . ':' . $z['id'], $verknuepft, true)))),
                // Themenkarte: Felder der Person und Listen von Angaben
                'felder' => array_values($karten[$merkmal]['felder'] ?? []),
                'angaben' => array_intersect_key($angaben, array_flip($karten[$merkmal]['listen'] ?? [])),
            ];
        };

        $zeilen = array_map($zeile, $katalog);

        foreach (array_keys($eintraege) as $merkmal) {
            in_array((string) $merkmal, $katalog, true) || $zeilen[] = $zeile((string) $merkmal);
        }

        return $zeilen;
    }

    /**
     * Den am Merkmal gewählten Vorgang ergänzen, wenn er nicht schon über den Standardvorgang dabei ist.
     *
     * @param list<array{id: string, name: string, status: string}> $vorgaenge
     * @return list<array{id: string, name: string, status: string}>
     */
    private function mitVorgangDesMerkmals(array $vorgaenge, ?Entity $m): array
    {
        $id = $m?->get('vorgangId');
        $c = $id && !in_array($id, array_column($vorgaenge, 'id'), true) ? $this->entityManager->getEntityById('Case', $id) : null;

        return $c ? [...$vorgaenge, ['id' => $c->getId(), 'name' => (string) $c->get('name'), 'status' => (string) $c->get('status')]] : $vorgaenge;
    }

    /**
     * Rollen (Bezeichnungen) einer Stammblatt-Zeile laut Katalog.
     *
     * @return list<string>
     */
    public function rollenDerZeile(string $bereich, string $merkmal): array
    {
        $rollen = $this->beteiligte->rollen();

        foreach ($this->bereiche() as $b) {
            if ($b['name'] === $bereich) {
                return array_values(array_filter(array_map(fn ($r) => $rollen[$r] ?? null, (array) (($b['rollen'] ?? [])[$merkmal] ?? []))));
            }
        }

        return [];
    }

    /**
     * Platzhalter: merkmale.<bereich> (Tabellenzeilen) und merkmale.<bereich>.text (erfasste Zeilen als Stichpunkte).
     *
     * @return array<string, string|list<array<string, string>>>
     */
    public function platzhalter(Entity $p, ?string $stichtag = null): array
    {
        $werte = [];

        foreach ($this->bereiche() as $b) {
            $zeilen = $this->zeilen($p->getId(), $b['name'], $stichtag);
            $werte['merkmale.' . $b['name']] = array_map(fn ($z) => [
                'merkmal' => $z['merkmal'],
                'istStand' => $z['istStand'],
                'ressourcen' => $z['ressourcen'],
                'wunsch' => $z['wunsch'],
                'ziel' => $z['ziel'],
                'quelle' => implode(', ', $z['quelle']),
                'status' => $z['status'],
                'quelleStatus' => implode(' · ', array_filter([implode(', ', $z['quelle']), self::STATUS[$z['status']] ?? ''])),
                'beteiligte' => implode("\n", array_column($z['beteiligte'], 'anzeige')),
                'seit' => $z['seit'] ? date('d.m.Y', strtotime($z['seit'])) : '',
                'nachweise' => implode(', ', array_column($z['nachweise'], 'name')),
            ], $zeilen);
            $werte['merkmale.' . $b['name'] . '.text'] = implode("\n", array_filter(array_map(fn ($z) => $this->kurz($z), $zeilen)));
        }

        // eigeneFelder: je eigenes Feld eine Tabellenzeile (Stammblatt, Abschnitt „Eigene Felder“)
        $labels = array_column($this->bereiche(), 'label', 'name');
        $feldwerte = $this->feldwerte->alle($p, '');
        $werte['eigeneFelder'] = [];

        foreach ($this->eigeneFelder() as $bereich => $zeilen) {
            foreach ($zeilen as $merkmal => $felder) {
                foreach ($felder as $f) {
                    $werte['eigeneFelder'][] = ['bereich' => (string) ($labels[$bereich] ?? $bereich), 'merkmal' => $merkmal,
                        'label' => $this->language->translateLabel($f, 'fields', 'Betreuter'), 'wert' => (string) ($feldwerte[$f] ?? '')];
                }
            }
        }

        return $werte;
    }

    /** Vor dem Speichern: Name = Merkmal, Zuständigkeit von der Person; ein neuer Stand beendet den vorherigen am Vortag. */
    public function vorbereiten(Entity $m): void
    {
        $m->set('name', $m->get('merkmal'));
        $vorher = $m->isNew() && $m->get('vorgaengerId') ? $this->entityManager->getEntityById('BetreuungMerkmal', $m->get('vorgaengerId')) : null;
        $vortag = $m->get('gueltigAb') ? date('Y-m-d', strtotime($m->get('gueltigAb') . ' -1 day')) : null;

        if ($vorher && $vortag && (!$vorher->get('gueltigBis') || $vorher->get('gueltigBis') > $vortag)) {
            $vorher->set('gueltigBis', $vortag);
            $this->entityManager->saveEntity($vorher);
        }

        $person = $m->isNew() && $m->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $m->get('betreuterId')) : null;

        if ($person) {
            $m->get('assignedUserId') || $m->set('assignedUserId', $person->get('assignedUserId'));
            $m->getLinkMultipleIdList('teams') || $m->set('teamsIds', $person->getLinkMultipleIdList('teams'));
        }
    }

    /**
     * @param array<string, mixed> $z
     */
    private function kurz(array $z): string
    {
        $zusatz = array_filter(['Wunsch' => $z['wunsch'], 'Ziel' => $z['ziel']]);

        if ($z['istStand'] === '' && !$zusatz) {
            return '';
        }

        $zusatzText = implode('; ', array_map(fn ($k, $v) => "$k: $v", array_keys($zusatz), $zusatz));

        return $z['merkmal'] . ': ' . trim($z['istStand'] . ($zusatzText !== '' ? ' (' . $zusatzText . ')' : ''));
    }
}
