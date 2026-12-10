<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Gespraeche;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Utils\Config;
use Espo\Core\Utils\Language;
use Espo\Modules\Betreuung\Tools\Brief\Berichtsdaten;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Gesprächsführung (Plan 26): Leitfäden, die Schritt für Schritt durch ein Gespräch führen und das Ergebnis in die Akte
 * schreiben. „Stammdaten aktualisieren“ geht die Bereiche des Stammblatts durch – je Zeile die Felder der Person und die
 * Einschätzung (Ist-Stand, Ressourcen, Wunsch). Gespeichert wird wie in den Karten: Personenfelder direkt
 * (Änderungsprotokoll), eine geänderte Einschätzung als neuer Stand „gültig ab heute“ (der alte endet gestern),
 * Unverändertes bleibt. Das Gespräch selbst wird auf Wunsch ein Kontaktnachweis mit Zusammenfassung.
 * „Jahresbericht-Gespräch“ (Plan 26b) folgt der Berichtsgliederung 1–7 (metadata app/betreuungGespraeche): je Abschnitt
 * die vorgesehenen Perspektiven, daneben die Antworten des letzten Gesprächs und passende Angaben aus der Akte; die
 * Antworten werden am Kontaktnachweis gespeichert (Berichtsgespraech) und füllen den Jahresbericht.
 */
class Gespraech
{
    public const LEITFADEN = ['stammdaten' => 'Stammdaten aktualisieren', 'jahresbericht' => Berichtsgespraech::LEITFADEN];
    /** Angaben aus der Akte, die im Jahresbericht-Gespräch neben einem Abschnitt stehen (Platzhalter → Bezeichnung) */
    private const AKTE = [
        'einnahmen.summe' => 'Einnahmen monatlich (€)', 'ausgaben.summe' => 'Ausgaben monatlich (€)', 'vermoegen.ende' => 'Vermögen heute',
        'vorgaenge.offen' => 'Offene Vorgänge', 'ziele.wuensche' => 'Wünsche laut Akte', 'ziele.umsetzung' => 'Bisherige Ziele und ihr Stand',
        'ziele.offen' => 'Offene Ziele', 'ziele.massnahmen' => 'Maßnahmen je Ziel', 'aufgaben.erledigt' => 'Erledigte Aufgaben',
        'kontakte' => 'Persönliche Kontakte', 'kooperation' => 'Kooperation mit Dritten',
    ];
    private const EINSCHAETZUNG = ['istStand', 'ressourcen', 'wunsch'];

    public function __construct(
        private EntityManager $entityManager,
        private Stammblatt $stammblatt,
        private Language $language,
        private Config $config,
        private Berichtsgespraech $berichtsgespraech,
        private Berichtsdaten $berichtsdaten,
    ) {}

    /**
     * @return array{name: string, label: string, schritte: list<array<string, mixed>>, werte: array<string, mixed>}
     */
    public function leitfaden(string $name, Entity $person): array
    {
        if ($name === 'jahresbericht') {
            return $this->jahresbericht($person);
        }

        $schritte = [];
        $werte = [];

        foreach ($this->stammblatt->bereiche() as $b) {
            $zeilen = [];

            foreach ($this->stammblatt->zeilen($person->getId(), $b['name']) as $z) {
                foreach ($z['felder'] ?? [] as $feld) {
                    $werte[$feld] = $person->get($feld);
                }

                $zeilen[] = [
                    'merkmal' => $z['merkmal'],
                    'felder' => $z['felder'] ?? [],
                    'angaben' => array_map(fn ($liste) => count((array) $liste), (array) ($z['angaben'] ?? [])),
                    'beteiligte' => array_column($z['beteiligte'] ?? [], 'anzeige'),
                    'einschaetzung' => ['id' => $z['id'], 'istStand' => $z['istStand'], 'ressourcen' => $z['ressourcen'],
                        'wunsch' => $z['wunsch'], 'seit' => $z['seit'] ?? null],
                ];
            }

            $schritte[] = ['bereich' => $b['name'], 'label' => $b['label'], 'zeilen' => $zeilen];
        }

        return ['name' => $name, 'label' => self::LEITFADEN[$name] ?? $name, 'schritte' => $schritte, 'werte' => $werte];
    }

    /**
     * d: felder {feld: wert}, einschaetzungen [{bereich, merkmal, istStand, ressourcen, wunsch}],
     * kontakt {kontaktart, datum, uhrzeit, dauer, ort, notiz} (ohne: kein Kontaktnachweis) oder kontaktnachweisId: an einen
     * bestehenden Kontaktnachweis der Person anhängen (Stammdaten im Anschluss an das Erstgespräch, Plan 26c).
     *
     * @return array{felder: int, einschaetzungen: int, ignoriert: list<string>, kontaktnachweisId: ?string}
     */
    public function speichern(Entity $person, string $name, stdClass $d): array
    {
        if ($name === 'jahresbericht') {
            return $this->jahresberichtSpeichern($person, $d);
        }

        $erlaubt = [];
        $zeilen = [];

        foreach ($this->leitfaden($name, $person)['schritte'] as $s) {
            foreach ($s['zeilen'] as $z) {
                $erlaubt = [...$erlaubt, ...$z['felder']];
                $zeilen[$s['bereich'] . '|' . $z['merkmal']] = $z['einschaetzung'] + ['bereich' => $s['bereich'], 'bereichLabel' => $s['label']];
            }
        }

        $zusammenfassung = [];
        $ignoriert = [];
        $felder = 0;

        foreach ((array) ($d->felder ?? []) as $feld => $wert) {
            if (!in_array($feld, $erlaubt, true)) {
                $ignoriert[] = (string) $feld;

                continue;
            }

            $vorher = $person->get($feld);
            $wert = is_string($wert) ? (trim($wert) === '' ? null : trim($wert)) : $wert;

            if ($this->gleich($vorher, $wert)) {
                continue;
            }

            $person->set($feld, $wert);
            $zusammenfassung[] = $this->language->translateLabel((string) $feld, 'fields', 'Betreuter') . ': '
                . ($this->text($vorher) ?: '–') . ' → ' . ($this->text($wert) ?: '–');
            $felder++;
        }

        $felder && $this->entityManager->saveEntity($person);
        $einschaetzungen = 0;

        foreach ((array) ($d->einschaetzungen ?? []) as $e) {
            $e = (object) $e;
            $z = $zeilen[($e->bereich ?? '') . '|' . ($e->merkmal ?? '')] ?? null;

            if (!$z) {
                continue;
            }

            $neu = array_combine(self::EINSCHAETZUNG, array_map(fn ($f) => trim((string) ($e->$f ?? '')), self::EINSCHAETZUNG));
            $alt = array_combine(self::EINSCHAETZUNG, array_map(fn ($f) => trim((string) ($z[$f] ?? '')), self::EINSCHAETZUNG));

            if ($neu === $alt || (!$z['id'] && !array_filter($neu))) {
                continue;
            }

            $vorgaenger = $z['id'] ? $this->entityManager->getEntityById('BetreuungMerkmal', $z['id']) : null;
            $this->entityManager->createEntity('BetreuungMerkmal', array_map(fn ($v) => $v === '' ? null : $v, $neu) + [
                'betreuterId' => $person->getId(),
                'bereich' => $z['bereich'],
                'merkmal' => $e->merkmal,
                'quelle' => ['P'],
                'status' => $vorgaenger?->get('status') ?: null,
                'gueltigAb' => date('Y-m-d'),
                'vorgaengerId' => $vorgaenger?->getId(),
            ]);
            $zusammenfassung[] = 'Einschätzung ' . $z['bereichLabel'] . ' / ' . $e->merkmal . ': '
                . ($neu['istStand'] !== '' ? $neu['istStand'] : 'aktualisiert');
            $einschaetzungen++;
        }

        $kontakt = isset($d->kontakt) ? (object) $d->kontakt : null;
        $kontaktnachweisId = !empty($d->kontaktnachweisId) ? $this->anhaengen($person, (string) $d->kontaktnachweisId, $zusammenfassung)
            : ($kontakt ? $this->kontaktnachweis($person, $name, $kontakt, $zusammenfassung)->getId() : null);

        return ['felder' => $felder, 'einschaetzungen' => $einschaetzungen, 'ignoriert' => $ignoriert, 'kontaktnachweisId' => $kontaktnachweisId];
    }

    /**
     * @return array{name: string, label: string, art: string, perspektiven: array<string, string>, schritte: list<array<string, mixed>>,
     *     empfehlung: array{optionen: list<string>, vorjahr: ?int}, vorjahrDatum: ?string}
     */
    private function jahresbericht(Entity $person): array
    {
        $k = $this->berichtsgespraech->katalog();
        $vorjahr = $this->berichtsgespraech->letztes($person->getId());
        $alt = Berichtsgespraech::daten($vorjahr);
        $akte = $this->berichtsdaten->werte($person, date('Y-m-d'));
        $schritte = [];

        foreach ($k['jahresbericht']['schritte'] as $s) {
            $schritte[] = ['bereich' => $s['nr'], 'label' => $s['label'], 'abschnitte' => array_map(fn ($a) => [
                'nr' => $a['nr'],
                'titel' => $a['titel'],
                'hinweis' => trim(($a['vorspann'] ?? '') . ' ' . $a['hinweis'] . ' ' . ($a['nachsatz'] ?? '')),
                'perspektiven' => $a['perspektiven'],
                'vorjahr' => (object) ($alt['antworten'][$a['nr']] ?? []),
                'akte' => array_values(array_filter(array_map(fn ($ph) => ['label' => self::AKTE[$ph] ?? $ph,
                    'wert' => is_scalar($akte[$ph] ?? null) ? trim((string) $akte[$ph]) : ''], $a['akte'] ?? []), fn ($x) => $x['wert'] !== '')),
            ], $s['abschnitte'])];
        }

        return ['name' => 'jahresbericht', 'label' => Berichtsgespraech::LEITFADEN, 'art' => 'bericht', 'perspektiven' => $k['perspektiven'],
            'schritte' => $schritte, 'empfehlung' => ['optionen' => $k['jahresbericht']['empfehlung'], 'vorjahr' => $alt['empfehlung']],
            'vorjahrDatum' => $vorjahr?->get('dateStart') ? substr((string) $vorjahr->get('dateStart'), 0, 10) : null];
    }

    /**
     * d: antworten {nr: {perspektive: text}}, empfehlung (Nummer oder null), kontakt {…} – der Kontaktnachweis trägt die Antworten.
     *
     * @return array{abschnitte: int, kontaktnachweisId: string}
     */
    private function jahresberichtSpeichern(Entity $person, stdClass $d): array
    {
        $k = $this->berichtsgespraech->katalog();
        $antworten = [];
        $text = [];

        foreach ($k['jahresbericht']['schritte'] as $s) {
            foreach ($s['abschnitte'] as $a) {
                $eingabe = (array) ($d->antworten->{$a['nr']} ?? []);
                $werte = array_filter(array_map(fn ($p) => trim((string) ($eingabe[$p] ?? '')), array_combine($a['perspektiven'], $a['perspektiven'])),
                    fn ($v) => $v !== '');

                if ($werte) {
                    $antworten[$a['nr']] = $werte;
                    $text[] = $a['nr'] . ' ' . $a['titel'] . "\n" . implode("\n", array_map(fn ($p, $v) => $k['perspektiven'][$p] . ': ' . $v,
                        array_keys($werte), $werte));
                }
            }
        }

        $optionen = $k['jahresbericht']['empfehlung'];
        $empfehlung = isset($d->empfehlung) && is_numeric($d->empfehlung) && isset($optionen[(int) $d->empfehlung]) ? (int) $d->empfehlung : null;
        $empfehlung !== null && $text[] = 'Einschätzung: ' . $optionen[$empfehlung];
        $kontakt = isset($d->kontakt) ? (object) $d->kontakt : new stdClass();
        $m = $this->kontaktnachweis($person, 'jahresbericht', $kontakt, [], implode("\n\n", $text) ?: 'Keine Antworten erfasst.');
        $m->set('gespraech', ['antworten' => (object) $antworten, 'empfehlung' => $empfehlung]);
        $this->entityManager->saveEntity($m);

        return ['abschnitte' => count($antworten), 'kontaktnachweisId' => $m->getId()];
    }

    /**
     * Zusammenfassung an einen bestehenden Kontaktnachweis derselben Person anhängen.
     *
     * @param list<string> $zusammenfassung
     * @throws BadRequest
     */
    private function anhaengen(Entity $person, string $id, array $zusammenfassung): string
    {
        $m = $this->entityManager->getEntityById('Meeting', $id);

        if (!$m || $m->get('parentType') !== 'Betreuter' || $m->get('parentId') !== $person->getId()) {
            throw new BadRequest('Der Kontaktnachweis gehört nicht zu dieser Person.');
        }

        $text = $zusammenfassung ? "Stammdaten:\n- " . implode("\n- ", $zusammenfassung) : 'Stammdaten: keine Änderungen.';
        $m->set('description', trim((string) $m->get('description') . "\n\n" . $text));
        $this->entityManager->saveEntity($m);

        return $m->getId();
    }

    /** @param list<string> $zusammenfassung */
    private function kontaktnachweis(Entity $person, string $name, stdClass $k, array $zusammenfassung, ?string $inhalt = null): Entity
    {
        $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($k->datum ?? '')) ? $k->datum : date('Y-m-d');
        $notiz = trim((string) ($k->notiz ?? ''));
        $text = implode("\n", array_filter([$notiz, $inhalt ?? ($zusammenfassung ? "Geändert:\n- " . implode("\n- ", $zusammenfassung) : 'Keine Änderungen.')]));

        return $this->entityManager->createEntity('Meeting', $this->zeitraum($datum, (string) ($k->uhrzeit ?? ''), max(0, (int) ($k->dauer ?? 0)) ?: 30) + [
            'name' => self::LEITFADEN[$name] ?? $name,
            'leitfaden' => self::LEITFADEN[$name] ?? null,
            'kontaktart' => trim((string) ($k->kontaktart ?? '')) ?: 'Hausbesuch',
            'mitWem' => 'mit der Person',
            'status' => 'Held',
            'ort' => trim((string) ($k->ort ?? '')) ?: null,
            'description' => $text,
            'parentType' => 'Betreuter',
            'parentId' => $person->getId(),
            'assignedUserId' => $person->get('assignedUserId'),
            'teamsIds' => $person->getLinkMultipleIdList('teams'),
        ]);
    }

    private function gleich(mixed $a, mixed $b): bool
    {
        $norm = function ($v) {
            if (is_array($v)) {
                $v = array_values(array_filter(array_map('strval', $v), fn ($x) => $x !== ''));
                sort($v);

                return $v ?: null;
            }

            return $v === '' ? null : (is_bool($v) || $v === null ? $v : (string) $v);
        };

        return $norm($a) === $norm($b);
    }

    private function text(mixed $v): string
    {
        return is_array($v) ? implode(', ', $v) : (is_bool($v) ? ($v ? 'ja' : 'nein') : (string) $v);
    }

    /** @return array<string, mixed> */
    private function zeitraum(string $datum, string $uhrzeit, int $minuten): array
    {
        if (!preg_match('/^\d{2}:\d{2}$/', $uhrzeit)) {
            return ['isAllDay' => true, 'dateStartDate' => $datum, 'dateEndDate' => $datum];
        }

        $start = new DateTimeImmutable("$datum $uhrzeit", new DateTimeZone($this->config->get('timeZone') ?: 'UTC'));
        $utc = new DateTimeZone('UTC');

        return ['dateStart' => $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            'dateEnd' => $start->modify("+$minuten minutes")->setTimezone($utc)->format('Y-m-d H:i:s')];
    }
}
