<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Vorgaenge;

use Espo\Core\Utils\Language;
use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Brief\Aktentext;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Standardvorgänge (ADR 0001, 0012): Katalog der Themen-Vorgänge, die alle Stammdaten abdecken. Aus der Akte werden
 * Vorgänge vorgeschlagen – mit Begründung (Beteiligte in der zuständigen Rolle, erfasste Stammblatt-Zeilen, gefüllte
 * Felder, laufende Zahlungen, Vermögensposten); vorhandene Vorgänge (gleicher Standardvorgang oder Name) werden erkannt.
 * Angelegt wird ein Vorgang mit Institution und Kontakten aus der Rolle und einer Beschreibung aus der Akte.
 * Mitgeliefert: metadata/app/betreuungStandardvorgaenge.
 */
class Standardvorgaenge
{
    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Language $language,
        private Aktentext $aktentext,
        private Beteiligte $beteiligte,
        private Themen $themen,
    ) {}

    /**
     * @return list<array<string, string>>
     */
    public function katalog(): array
    {
        return array_values((array) $this->metadata->get(['app', 'betreuungStandardvorgaenge', 'vorgaenge']));
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function zeilenListe(string $text): array
    {
        return $this->themen->zeilenListe($text);
    }

    /**
     * Alle aktiven Standardvorgänge mit Gründen aus der Akte und vorhandenem Vorgang; empfohlen = Grund, aber noch kein Vorgang.
     *
     * @return list<array<string, mixed>>
     */
    public function vorschlaege(Entity $person): array
    {
        $werte = $this->aktentext->werte($person);
        $heute = date('Y-m-d');
        $beteiligte = array_filter($this->beteiligte->liste($person->getId()), fn ($z) => $z['aktiv'] && $z['rolle'] !== '');
        $merkmale = [];

        foreach ($this->entityManager->getRDBRepository('BetreuungMerkmal')->where(['betreuterId' => $person->getId(),
            'istStand!=' => null, 'OR' => [['gueltigBis' => null], ['gueltigBis>=' => $heute]]])->find() as $m) {
            trim((string) $m->get('istStand')) !== '' && $merkmale[$m->get('bereich') . '|' . $m->get('merkmal')] = (string) $m->get('merkmal');
        }

        $zahlungen = array_map(fn ($z) => (string) $z->get('name'), iterator_to_array($this->entityManager->getRDBRepository('BetreuungZahlung')
            ->where(['betreuterId' => $person->getId(), 'OR' => [['ende' => null], ['ende>=' => $heute]]])->find()));
        $vorgaenge = iterator_to_array($this->entityManager->getRDBRepository('Case')->where(['betreuterId' => $person->getId()])
            ->order('createdAt', 'DESC')->find());
        $liste = [];

        foreach ($this->themen->aktive() as $sv) {
            $name = $this->name($sv, $werte);
            $rollen = array_filter(array_map('trim', preg_split('/\R/', (string) $sv->get('rollen')) ?: []));
            $gruende = [];

            foreach ($beteiligte as $z) {
                in_array($z['rolle'], $rollen, true) && $gruende[] = 'Beteiligte: ' . $z['name'] . ' (' . $z['rolle'] . ')';
            }

            foreach ($this->themen->zeilenListe((string) $sv->get('stammblattZeilen')) as [$b, $m]) {
                isset($merkmale["$b|$m"]) && $gruende[] = 'Stammblatt: ' . $m;
            }

            foreach (array_filter(array_map('trim', preg_split('/\R/', (string) $sv->get('signale')) ?: [])) as $signal) {
                [$art, $wert] = array_pad(explode(':', $signal, 2), 2, '');
                $gruende = [...$gruende, ...$this->signal($person, $art, trim($wert), $zahlungen)];
            }

            $vorhanden = null;

            foreach ($vorgaenge as $c) {
                if ($c->get('standardvorgangId') === $sv->getId() || mb_strtolower((string) $c->get('name')) === mb_strtolower($name)) {
                    $vorhanden = ['id' => $c->getId(), 'name' => (string) $c->get('name'), 'status' => (string) $c->get('status')];
                    break;
                }
            }

            $liste[] = ['id' => $sv->getId(), 'kennung' => (string) $sv->get('kennung'), 'name' => $name,
                'vorgangsart' => (string) $sv->get('vorgangsart'), 'aufgabenkreis' => (string) $sv->get('aufgabenkreis'),
                'gruende' => array_values(array_unique($gruende)), 'vorhanden' => $vorhanden,
                'empfohlen' => $gruende && !$vorhanden];
        }

        return $liste;
    }

    public function anlegen(Entity $person, Entity $sv): Entity
    {
        $werte = $this->aktentext->werte($person);
        $rollen = array_filter(array_map('trim', preg_split('/\R/', (string) $sv->get('rollen')) ?: []));
        $zustaendig = array_filter($this->beteiligte->liste($person->getId()), fn ($z) => $z['aktiv'] && in_array($z['rolle'], $rollen, true));
        $ids = fn (string $typ) => array_values(array_column(array_filter($zustaendig, fn ($z) => $z['typ'] === $typ), 'id'));

        return $this->entityManager->createEntity('Case', [
            'name' => $this->name($sv, $werte),
            'vorgangsart' => $sv->get('vorgangsart'),
            'status' => 'Offen',
            'betreuterId' => $person->getId(),
            'accountId' => $ids('Account')[0] ?? null,
            'contactsIds' => $ids('Contact'),
            'description' => $this->aktentext->fuellen((string) $sv->get('beschreibung'), $werte),
            'standardvorgangId' => $sv->getId(),
            'assignedUserId' => $person->get('assignedUserId'),
            'teamsIds' => $person->getLinkMultipleIdList('teams'),
        ]);
    }

    /**
     * @param array<string, mixed> $werte
     */
    private function name(Entity $sv, array $werte): string
    {
        // fehlender Platzhalter im Namen: Trennzeichen am Ende weglassen („Mietwohnung – “ → „Mietwohnung“)
        return (string) preg_replace('/[\s–-]+$/u', '', $this->aktentext->fuellen((string) $sv->get('name'), $werte, ''));
    }

    /**
     * @param list<string> $zahlungen
     * @return list<string>
     */
    private function signal(Entity $person, string $art, string $wert, array $zahlungen): array
    {
        if ($art === 'feld' && $wert !== '') {
            $v = $person->get($wert);
            $text = is_array($v) ? implode(', ', $v) : (is_bool($v) ? ($v ? 'ja' : '') : trim((string) $v));

            return $text !== '' ? [$this->language->translateLabel($wert, 'fields', 'Betreuter') . ': ' . mb_strimwidth($text, 0, 60, '…')] : [];
        }

        if ($art === 'zahlung' && $wert !== '') {
            return array_map(fn ($n) => 'Zahlung: ' . $n, array_values(array_filter($zahlungen, fn ($n) => mb_stripos($n, $wert) !== false)));
        }

        if ($art === 'vermoegen' && in_array($wert, ['Vermögen', 'Verbindlichkeit'], true)) {
            $n = $this->entityManager->getRDBRepository('BetreuungVermoegen')
                ->where(['betreuterId' => $person->getId(), 'seite' => $wert, 'aufgeloestAm' => null])->count();

            return $n ? [$n . ($wert === 'Vermögen' ? ' Vermögensposten' : ($n === 1 ? ' Verbindlichkeit' : ' Verbindlichkeiten'))] : [];
        }

        return [];
    }
}
