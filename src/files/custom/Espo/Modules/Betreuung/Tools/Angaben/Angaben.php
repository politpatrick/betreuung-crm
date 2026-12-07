<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Angaben;

use Espo\Core\Utils\Metadata;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Angaben der Themenkarten (ADR 0013): Diagnosen, Medikamente, Allergien und Hilfsmittel als Listeneinträge statt
 * Freitextfeldern. Arten und Grundlisten in metadata/app/betreuungAngaben; Diagnosen werden im ICD-10-GM gesucht
 * (Daten/icd10gm.json, erzeugt mit tools/icd-erzeugen.py), die anderen Arten in Grundliste und schon benutzten Werten.
 * Für Vorlagen gibt es die bisherigen Platzhalter ({{betreuter.diagnosen}} …) und Tabellenlisten angaben.<art>.
 */
class Angaben
{
    /** Bisherige Freitextfelder der Person und ihre Art (Übernahme, alte Signale „feld:…“). */
    public const ALTFELDER = ['diagnosen' => 'diagnose', 'notfallDiagnosen' => 'diagnose', 'medikamente' => 'medikament',
        'allergien' => 'allergie', 'hilfsmittel' => 'hilfsmittel'];
    private const TREFFER = 30;

    /** @var ?array{meta: array<string, string>, kodes: list<array{0: string, 1: string, 2: string}>, suche: list<string>} */
    private static ?array $icd = null;

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
    ) {}

    /**
     * @return array<string, array{label: string, einzeln: string, platzhalter: string, katalog?: string, grundliste?: list<string>}>
     */
    public function arten(): array
    {
        return (array) $this->metadata->get(['app', 'betreuungAngaben', 'arten']);
    }

    /**
     * Vorschläge zur Eingabe: jedes Wort muss vorkommen (Umlaute egal). Diagnosen aus dem ICD-10-GM (Kode zuerst, dann
     * allgemeinere Kodes), sonst Grundliste und im Büro schon benutzte Bezeichnungen.
     *
     * @return list<array{name: string, code?: string, hinweis?: string}>
     */
    public function vorschlaege(string $art, string $suche): array
    {
        $woerter = array_values(array_filter(preg_split('/\s+/u', self::norm($suche)) ?: []));

        if (!isset($this->arten()[$art]) || !$woerter) {
            return [];
        }

        if (($this->arten()[$art]['katalog'] ?? '') === 'icd') {
            return $this->icdSuche($woerter);
        }

        $benutzt = array_map(fn ($e) => (string) $e->get('name'), iterator_to_array($this->entityManager->getRDBRepository('BetreuungAngabe')
            ->select(['name'])->distinct()->where(['art' => $art])->order('name')->find()));
        $namen = [];

        foreach ([...($this->arten()[$art]['grundliste'] ?? []), ...$benutzt] as $name) {
            $n = self::norm($name);
            $passt = !array_filter($woerter, fn ($w) => !str_contains($n, $w));
            $passt && !isset($namen[$n]) && $namen[$n] = ['name' => $name];
        }

        return array_slice(array_values($namen), 0, self::TREFFER);
    }

    public function icdQuelle(): string
    {
        return (string) ($this->icd()['meta']['quelle'] ?? '');
    }

    /**
     * Angaben der Person zum Stichtag (seit ≤ Stichtag ≤ bis), je Art in Katalogreihenfolge.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function liste(string $personId, ?string $stichtag = null): array
    {
        $stichtag ??= date('Y-m-d');
        $liste = array_fill_keys(array_keys($this->arten()), []);

        foreach ($this->entityManager->getRDBRepository('BetreuungAngabe')
            ->where(['betreuterId' => $personId,
                'OR' => [['seit' => null], ['seit<=' => $stichtag]],
                'AND' => [['OR' => [['bis' => null], ['bis>=' => $stichtag]]]]])
            ->order('nummer')->find() as $e) {
            $z = [
                'id' => $e->getId(),
                'art' => (string) $e->get('art'),
                'name' => (string) $e->get('name'),
                'code' => (string) $e->get('code'),
                'notfall' => (bool) $e->get('notfall'),
                'dosierung' => (string) $e->get('dosierung'),
                'bedarf' => (bool) $e->get('bedarf'),
                'reaktion' => (string) $e->get('reaktion'),
                'seit' => $e->get('seit'),
                'bis' => $e->get('bis'),
                'kontakt' => (string) $e->get('kontaktName'),
                'institution' => (string) $e->get('institutionName'),
                'nachweis' => $e->get('nachweisId') ? ['id' => $e->get('nachweisId'), 'name' => (string) $e->get('nachweisName')] : null,
            ];
            isset($liste[$z['art']]) && $liste[$z['art']][] = $z + ['anzeige' => self::anzeige($z)];
        }

        return $liste;
    }

    /**
     * Platzhalter: betreuter.<platzhalter> je Art (eine Zeile je Angabe), betreuter.notfallDiagnosen und angaben.<art>.
     *
     * @return array<string, string|list<array<string, string>>>
     */
    public function platzhalter(Entity $person, ?string $stichtag = null): array
    {
        $werte = [];

        foreach ($this->liste($person->getId(), $stichtag) as $art => $eintraege) {
            $werte['betreuter.' . ($this->arten()[$art]['platzhalter'] ?? $art)] = implode("\n", array_column($eintraege, 'anzeige'));
            $werte['angaben.' . $art] = array_map(fn ($z) => array_map(fn ($v) => is_array($v) ? (string) ($v['name'] ?? '')
                : (is_bool($v) ? ($v ? 'ja' : '') : (string) $v), $z), $eintraege);

            if ($art === 'diagnose') {
                $werte['betreuter.notfallDiagnosen'] = implode("\n", array_column(array_filter($eintraege, fn ($z) => $z['notfall']), 'anzeige'));
            }
        }

        return $werte;
    }

    /**
     * Freitext (eine Angabe je Zeile, Aufzählungszeichen weg) als Angaben übernehmen; vorhandene gleiche Bezeichnungen
     * nicht doppelt, sie bekommen nur $werte (z. B. notfall). Gibt die Zahl neuer Angaben zurück.
     *
     * @param array<string, mixed> $werte
     */
    public function uebernehmen(string $personId, string $art, string $text, array $werte = []): int
    {
        $person = $this->entityManager->getEntityById('Betreuter', $personId);
        $repo = $this->entityManager->getRDBRepository('BetreuungAngabe');
        $neu = 0;

        foreach (preg_split('/\R/u', $text) ?: [] as $zeile) {
            $name = mb_substr(trim((string) preg_replace('/^[\s\-–•*·]+/u', '', $zeile)), 0, 255);

            if ($name === '' || !$person) {
                continue;
            }

            $da = $repo->where(['betreuterId' => $personId, 'art' => $art, 'name' => $name])->findOne();

            if ($da) {
                $werte && $this->entityManager->saveEntity($da->set($werte));
                continue;
            }

            $this->entityManager->createEntity('BetreuungAngabe', $werte + ['betreuterId' => $personId, 'art' => $art, 'name' => $name,
                'assignedUserId' => $person->get('assignedUserId'), 'teamsIds' => $person->getLinkMultipleIdList('teams')]);
            $neu++;
        }

        return $neu;
    }

    /** @param array<string, mixed> $z */
    public static function anzeige(array $z): string
    {
        return match ($z['art']) {
            'diagnose' => trim($z['code'] . ' ' . $z['name']),
            'medikament' => trim($z['name'] . ' ' . $z['dosierung']) . ($z['bedarf'] ? ' (Bedarf)' : ''),
            'allergie' => $z['name'] . ($z['reaktion'] !== '' ? ' (' . $z['reaktion'] . ')' : ''),
            default => $z['name'] . ($z['institution'] !== '' ? ' (' . $z['institution'] . ')' : ''),
        };
    }

    /**
     * @param list<string> $woerter
     * @return list<array{name: string, code: string, hinweis?: string}>
     */
    private function icdSuche(array $woerter): array
    {
        $icd = $this->icd();
        $suche = implode(' ', $woerter);
        $treffer = [];

        foreach ($icd['kodes'] as $i => [$code, $titel, $einschluss]) {
            $c = mb_strtolower($code);
            $t = $icd['suche'][$i];
            $rang = match (true) {
                $c === $suche => 0,
                str_starts_with($c, $suche) => 1,
                !array_filter($woerter, fn ($w) => !str_contains($t, $w)) => 2,
                !array_filter($woerter, fn ($w) => !str_contains($t . ' ' . self::norm($einschluss), $w)) => 3,
                default => null,
            };

            $rang !== null && $treffer[] = [$rang, strlen($code), $code, $titel, $rang === 3 ? $einschluss : ''];
        }

        sort($treffer);

        return array_map(fn ($x) => ['name' => $x[3], 'code' => $x[2]] + ($x[4] !== '' ? ['hinweis' => $x[4]] : []),
            array_slice($treffer, 0, self::TREFFER));
    }

    /** @return array{meta: array<string, string>, kodes: list<array{0: string, 1: string, 2: string}>, suche: list<string>} */
    private function icd(): array
    {
        if (self::$icd === null) {
            $d = json_decode((string) file_get_contents(__DIR__ . '/../../Daten/icd10gm.json'), true) ?: ['meta' => [], 'kodes' => []];
            $d['suche'] = array_map(fn ($k) => self::norm($k[1]), $d['kodes']);
            self::$icd = $d;
        }

        return self::$icd;
    }

    private static function norm(string $s): string
    {
        return strtr(mb_strtolower(trim($s)), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'é' => 'e']);
    }
}
