<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Vorgaenge;

use Espo\Core\Utils\Language;
use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Angaben\Angaben;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Brief\Aktentext;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Standardvorgänge (ADR 0001, 0012): Katalog der Themen-Vorgänge, die alle Stammdaten abdecken. Aus der Akte werden
 * Vorgänge vorgeschlagen – mit Begründung (Beteiligte in der zuständigen Rolle, erfasste Stammblatt-Zeilen, gefüllte
 * Felder, laufende Zahlungen, Vermögensposten); vorhandene Vorgänge (gleicher Standardvorgang oder Name) werden erkannt.
 * Angelegt wird ein Vorgang mit Institution und Kontakten aus der Rolle und einer Beschreibung aus der Akte. Im Vorgang
 * zeigt stammdaten() die Stammblatt-Zeilen, Felder und Beteiligten seines Standardvorgangs (immer aktuell).
 * Mitgeliefert: metadata/app/betreuungStandardvorgaenge.
 *
 * Hinweise aus der Akte (Feld „signale“, je Zeile einer; „a & b“: beide müssen zutreffen):
 *   feld:x            Feld der Person gefüllt          feld:x=Wert / feld:x!=Wert   Feld hat (nicht) diesen Wert
 *   aufgabenbereich:X Aufgabenbereich angeordnet       leistung:X                   laufende Zahlung dieser Leistungsart
 *   zahlung:Text      laufende Zahlung mit Text im Namen
 *   vermoegen:Vermögen|Verbindlichkeit|<Art>          genehmigung:Text             Genehmigung (beantragt/erteilt), Art enthält Text
 *   angabe:diagnose|medikament|allergie|hilfsmittel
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
        private Stammblatt $stammblatt,
        private Angaben $angaben,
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

        $zahlungen = array_map(fn ($z) => ['name' => (string) $z->get('name'), 'leistungsart' => (string) $z->get('leistungsart'),
            'kategorie' => (string) $z->get('kategorie')],
            iterator_to_array($this->entityManager->getRDBRepository('BetreuungZahlung')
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

            foreach (array_filter(array_map('trim', preg_split('/\R/', (string) $sv->get('signale')) ?: [])) as $zeile) {
                // „a & b“: nur wenn alle Teile zutreffen
                $teile = array_map(function ($signal) use ($person, $zahlungen) {
                    [$art, $wert] = array_pad(explode(':', trim($signal), 2), 2, '');

                    return $this->signal($person, $art, trim($wert), $zahlungen);
                }, explode(' & ', $zeile));
                !in_array([], $teile, true) && $gruende = [...$gruende, ...array_merge(...$teile)];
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

    /**
     * Stammdaten eines Vorgangs aus seinem Standardvorgang: Stammblatt-Zeilen (heutiger Stand), Felder aus den Hinweisen
     * („feld:…“) und die aktiven Beteiligten in den zuständigen Rollen. Ohne Standardvorgang leer.
     *
     * @return array{standardvorgang: ?array{id: string, name: string}, zeilen: list<array<string, mixed>>,
     *     felder: list<array{feld: string, label: string, wert: string}>, beteiligte: list<array<string, mixed>>}
     */
    public function stammdaten(Entity $case): array
    {
        $sv = $case->get('standardvorgangId') ? $this->entityManager->getEntityById('BetreuungStandardvorgang', $case->get('standardvorgangId')) : null;
        $person = $case->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $case->get('betreuterId')) : null;
        $leer = ['standardvorgang' => null, 'zeilen' => [], 'felder' => [], 'beteiligte' => []];

        if (!$sv || !$person) {
            return $leer;
        }

        $bereiche = array_column($this->stammblatt->bereiche(), 'label', 'name');
        $zeilen = [];
        $jeBereich = [];

        foreach ($this->themen->zeilenListe((string) $sv->get('stammblattZeilen')) as [$b, $m]) {
            $jeBereich[$b] ??= $this->stammblatt->zeilen($person->getId(), $b);

            foreach ($jeBereich[$b] as $z) {
                if ($z['merkmal'] === $m) {
                    $zeilen[] = ['bereich' => $b, 'bereichLabel' => (string) ($bereiche[$b] ?? $b)] + array_intersect_key($z,
                        array_flip(['id', 'merkmal', 'istStand', 'ressourcen', 'wunsch', 'ziel', 'quelle', 'status', 'seit', 'bis', 'nachweise', 'beteiligte']));
                }
            }
        }

        // Felder: aus den Themenkarten seiner Zeilen und aus den Hinweisen (feld:…, angabe:…), jedes einmal
        $namen = [];
        $karten = [];

        foreach ($this->stammblatt->bereiche() as $b) {
            foreach ((array) ($b['angaben'] ?? []) as $m => $a) {
                $karten[$b['name'] . '|' . $m] = $a;
            }
        }

        foreach ($this->themen->zeilenListe((string) $sv->get('stammblattZeilen')) as [$b, $m]) {
            foreach ($karten["$b|$m"]['felder'] ?? [] as $f) {
                $namen[] = 'feld:' . $f;
            }
            foreach ($karten["$b|$m"]['listen'] ?? [] as $l) {
                $namen[] = 'angabe:' . $l;
            }
        }

        foreach (array_filter(array_map('trim', preg_split('/[\r\n&]+/', (string) $sv->get('signale')) ?: [])) as $signal) {
            [$art, $wert] = $this->alsAngabe(...array_pad(explode(':', $signal, 2), 2, ''));
            in_array($art, ['feld', 'angabe'], true) && $wert !== '' && $namen[] = $art . ':' . ($art === 'feld' ? self::bedingung($wert)[0] : $wert);
        }

        $felder = [];

        foreach (array_unique($namen) as $name) {
            [$art, $feld] = explode(':', $name, 2);

            if ($art === 'angabe') {
                $felder[] = ['feld' => 'angabe:' . $feld, 'label' => (string) ($this->angaben->arten()[$feld]['label'] ?? $feld),
                    'wert' => implode("\n", array_column($this->angaben->liste($person->getId())[$feld] ?? [], 'anzeige'))];
            } elseif ($typ = $this->metadata->get(['entityDefs', 'Betreuter', 'fields', $feld, 'type'])) {
                $v = $person->get($feld);
                $typ === 'date' && $v && $v = date('d.m.Y', (int) strtotime((string) $v));
                // Mehrfachauswahl (auch leer) als Liste, Ja/Nein als Wort, sonst der übersetzte Wert
                $felder[] = ['feld' => $feld, 'label' => $this->language->translateLabel($feld, 'fields', 'Betreuter'),
                    'wert' => is_array($v) || is_object($v)
                        ? implode(', ', array_map(fn ($w) => $this->language->translateOption((string) $w, $feld, 'Betreuter'), (array) $v))
                        : (is_bool($v) ? ($v ? 'ja' : 'nein') : $this->language->translateOption(trim((string) $v), $feld, 'Betreuter'))];
            }
        }

        $rollen = array_filter(array_map('trim', preg_split('/\R/', (string) $sv->get('rollen')) ?: []));

        return [
            'standardvorgang' => ['id' => $sv->getId(), 'name' => (string) $sv->get('name')],
            'zeilen' => $zeilen,
            'felder' => $felder,
            'beteiligte' => array_values(array_filter($this->beteiligte->liste($person->getId()),
                fn ($z) => $z['aktiv'] && in_array($z['rolle'], $rollen, true))),
        ];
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
     * @param list<array{name: string, leistungsart: string, kategorie: string}> $zahlungen
     * @return list<string> Gründe (leer: trifft nicht zu)
     */
    private function signal(Entity $person, string $art, string $wert, array $zahlungen): array
    {
        [$art, $wert] = $this->alsAngabe($art, $wert);

        if ($art === 'angabe') {
            $n = count($this->angaben->liste($person->getId())[$wert] ?? []);

            return $n ? [($this->angaben->arten()[$wert]['label'] ?? $wert) . ': ' . $n] : [];
        }

        if ($art === 'feld' && $wert !== '') {
            [$feld, $op, $soll] = self::bedingung($wert);
            $v = $person->get($feld);
            $liste = is_array($v) ? array_map('strval', $v) : (is_bool($v) ? ($v ? ['ja'] : []) : array_filter([trim((string) $v)], 'strlen'));
            $label = $this->language->translateLabel($feld, 'fields', 'Betreuter');
            $text = implode(', ', array_map(fn ($w) => $this->language->translateOption($w, $feld, 'Betreuter'), $liste));
            $trifft = match ($op) {
                '=' => in_array($soll, $liste, true),
                '!=' => $liste !== [] && !in_array($soll, $liste, true),
                default => $liste !== [],
            };

            // „Pflegegrad 2“ statt „Pflegegrad: Pflegegrad 2“
            $text = mb_strimwidth($text, 0, 60, '…');

            return $trifft ? [str_starts_with($text, $label) ? $text : $label . ': ' . $text] : [];
        }

        if ($art === 'aufgabenbereich' && $wert !== '') {
            return in_array($wert, (array) $person->get('aufgabenkreise'), true)
                ? ['Aufgabenbereich: ' . $this->language->translateOption($wert, 'aufgabenkreise', 'Betreuter')] : [];
        }

        if ($art === 'leistung' && $wert !== '') {
            return array_map(fn ($z) => 'Zahlung: ' . $z['name'], array_values(array_filter($zahlungen, fn ($z) => $z['leistungsart'] === $wert)));
        }

        // Position der Zahlung im Stammblatt (z. B. „Mitgliedschaften, Abonnements“)
        if ($art === 'position' && $wert !== '') {
            return array_map(fn ($z) => 'Zahlung: ' . $z['name'], array_values(array_filter($zahlungen, fn ($z) => $z['kategorie'] === $wert)));
        }

        if ($art === 'zahlung' && $wert !== '') {
            return array_map(fn ($z) => 'Zahlung: ' . $z['name'], array_values(array_filter($zahlungen, fn ($z) => mb_stripos($z['name'], $wert) !== false)));
        }

        if ($art === 'vermoegen' && $wert !== '') {
            $seite = in_array($wert, ['Vermögen', 'Verbindlichkeit'], true);
            $n = $this->entityManager->getRDBRepository('BetreuungVermoegen')
                ->where(['betreuterId' => $person->getId(), ($seite ? 'seite' : 'art') => $wert, 'aufgeloestAm' => null])->count();

            return !$n ? [] : [$seite ? $n . ($wert === 'Vermögen' ? ' Vermögensposten' : ($n === 1 ? ' Verbindlichkeit' : ' Verbindlichkeiten'))
                : 'Vermögen: ' . $wert . ($n > 1 ? " ($n)" : '')];
        }

        if ($art === 'genehmigung' && $wert !== '') {
            return array_map(fn ($g) => 'Genehmigung: ' . $g->get('art') . ' (' . $g->get('status') . ')', iterator_to_array(
                $this->entityManager->getRDBRepository('BetreuungGenehmigung')->where(['betreuterId' => $person->getId(),
                    'art*' => '%' . $wert . '%', 'status' => ['Beantragt', 'Erteilt']])->find()));
        }

        return [];
    }

    /**
     * „wohnform=Eigene Wohnung“ → [wohnform, =, Eigene Wohnung]; „wohnform“ → [wohnform, '', ''].
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function bedingung(string $text): array
    {
        return preg_match('/^([A-Za-z0-9_]+)\s*(!=|=)\s*(.*)$/u', trim($text), $m) ? [$m[1], $m[2], trim($m[3])] : [trim($text), '', ''];
    }

    /**
     * Frühere Freitextfelder (feld:diagnosen …) gelten als Angaben; sonst unverändert.
     *
     * @return array{0: string, 1: string}
     */
    private function alsAngabe(string $art, string $wert): array
    {
        $wert = trim($wert);

        return $art === 'feld' && isset(Angaben::ALTFELDER[$wert]) ? ['angabe', Angaben::ALTFELDER[$wert]] : [$art, $wert];
    }
}
