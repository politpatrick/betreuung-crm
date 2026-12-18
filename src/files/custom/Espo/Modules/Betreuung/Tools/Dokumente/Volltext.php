<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Dokumente;

use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Paperless\Kennzeichen;
use Espo\Core\Acl;
use Espo\ORM\EntityManager;

/**
 * Volltextsuche in Dokumenten (Wunsch des Nutzers): sucht im erkannten Text der Dokumente in paperless (Suchindex mit
 * Wortformen) und grenzt damit die Liste der Dokumente ein – im Verzeichnis alle, am Reiter „Dokumente“ von Person bzw.
 * Vorgang deren; je Dokument die Fundstelle mit dem Suchwort.
 */
class Volltext
{
    public function __construct(
        private Client $client,
        private EntityManager $entityManager,
        private Acl $acl,
        private Kennzeichen $kennzeichen,
    ) {}

    /**
     * Dokumente in paperless zur Person (Tag) bzw. zum Vorgang (Feld „Vorgang“), zu denen es im CRM kein Dokument gibt
     * (z. B. noch im Posteingang).
     *
     * @return list<array{id: int, titel: string, datum: string}>
     * @throws Error
     */
    public function nurInPaperless(string $scope, string $id): array
    {
        $filter = $this->bezugFilter($scope, $id);

        if ($filter === null || !$this->client->isEnabled()) {
            return [];
        }

        $dokumente = $this->client->all('documents/', $filter + ['fields' => 'id,title,created']);
        $ids = array_map(fn ($d) => (int) $d['id'], $dokumente);
        $vorhanden = $ids ? array_map(fn ($d) => (int) $d->get('paperlessId'), iterator_to_array(
            $this->entityManager->getRDBRepository('Document')->select(['paperlessId'])->where(['paperlessId' => $ids])->find())) : [];

        return self::ohneDokument($dokumente, $vorhanden);
    }

    /**
     * Volltext als Eingrenzung der Liste: am Reiter „Dokumente“ von Person bzw. Vorgang (Wunsch des Nutzers, 15.12.2026)
     * deren Treffer, ohne Bezug (Verzeichnis) alle. Die Dokumente im CRM grenzen die Liste ein (Rechte prüft die Liste
     * selbst), je Dokument die Stelle aus dem Suchindex, nur für lesbare; was nur in paperless liegt, nur mit Bezug.
     *
     * @return array{enabled: bool, ids: list<string>, stellen: array<string, string>, nurPaperless: list<array{id: int, titel: string, datum: string}>}
     * @throws Error
     */
    public function treffer(string $q, ?string $scope = null, ?string $id = null): array
    {
        $filter = $scope !== null ? $this->bezugFilter($scope, (string) $id) : [];
        $leer = ['enabled' => true, 'ids' => [], 'stellen' => [], 'nurPaperless' => []];

        if (!$this->client->isEnabled()) {
            return ['enabled' => false] + $leer;
        }

        $q = mb_substr(trim($q), 0, 200);

        if ($filter === null || $q === '') {
            return $leer;
        }

        $dokumente = $this->client->all('documents/', $filter + ['query' => self::abfrage($q), 'fields' => 'id,title,created,__search_hit__']);
        $nummern = array_map(fn ($d) => (int) $d['id'], $dokumente);
        $zuordnung = [];
        $stellen = [];
        $nachladen = 20;
        $woerter = self::suchwoerter($q);
        $auszug = array_column(array_map(fn ($d) => [(int) $d['id'], self::ausschnitt($d['__search_hit__']['highlights'] ?? null)],
            $dokumente), 1, 0);

        foreach ($nummern ? $this->entityManager->getRDBRepository('Document')->where(['paperlessId' => $nummern])->find() : [] as $dokument) {
            $nummer = (int) $dokument->get('paperlessId');
            $zuordnung[$nummer] = $dokument->getId();

            if (!$this->acl->checkEntityRead($dokument)) {
                continue;
            }

            // Ohne Ausschnitt aus dem Suchindex: aus dem Text laden – je Suche nur für die ersten (eine Anfrage je Dokument)
            if (($auszug[$nummer] ?? '') === '' && $nachladen-- > 0) {
                $auszug[$nummer] = $this->auszugLaden($nummer, $woerter);
            }

            if (($auszug[$nummer] ?? '') !== '') {
                $stellen[$dokument->getId()] = $auszug[$nummer];
            }
        }

        $r = self::aufteilen($dokumente, $zuordnung);

        return ['enabled' => true, 'ids' => $r['ids'], 'stellen' => $stellen, 'nurPaperless' => $scope !== null ? $r['nurPaperless'] : []];
    }

    /**
     * @param list<array<string, mixed>> $dokumente paperless-Treffer (id, title, created)
     * @param array<int, string> $zuordnung paperless-Nummer → Dokument im CRM
     * @return array{ids: list<string>, nurPaperless: list<array{id: int, titel: string, datum: string}>}
     */
    public static function aufteilen(array $dokumente, array $zuordnung): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($d) => $zuordnung[(int) $d['id']] ?? null, $dokumente))));

        return ['ids' => $ids, 'nurPaperless' => self::ohneDokument($dokumente, array_keys($zuordnung))];
    }

    /**
     * @param list<array<string, mixed>> $dokumente paperless-Dokumente (id, title, created)
     * @param list<int> $vorhanden paperless-Nummern, zu denen es ein Dokument im CRM gibt
     * @return list<array{id: int, titel: string, datum: string}> neueste zuerst
     */
    public static function ohneDokument(array $dokumente, array $vorhanden): array
    {
        $liste = array_values(array_map(fn ($d) => ['id' => (int) $d['id'], 'titel' => (string) ($d['title'] ?? ''),
            'datum' => substr((string) ($d['created'] ?? ''), 0, 10)],
            array_filter($dokumente, fn ($d) => !in_array((int) $d['id'], $vorhanden, true))));
        usort($liste, fn ($a, $b) => strcmp($b['datum'], $a['datum']));

        return $liste;
    }

    /**
     * paperless-Filter für die Dokumente einer Person (ihr Tag) oder eines Vorgangs (Feld „Vorgang“), wenn der Benutzer
     * den Datensatz lesen darf (sonst Fehler); null, solange es in paperless noch nichts dazu geben kann.
     *
     * @return ?array<string, int|string>
     * @throws BadRequest
     * @throws Forbidden
     * @throws NotFound
     */
    private function bezugFilter(string $scope, string $id): ?array
    {
        if (!in_array($scope, ['Betreuter', 'Case'], true)) {
            throw new BadRequest('Bezug nur Person oder Vorgang.');
        }

        $bezug = $this->entityManager->getEntityById($scope, $id);

        if (!$bezug) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($bezug)) {
            throw new Forbidden();
        }

        if ($scope === 'Betreuter') {
            $tag = (int) $bezug->get('paperlessTagId');

            return $tag ? ['tags__id__all' => $tag] : null;
        }

        $feld = $this->client->isEnabled() ? $this->kennzeichen->vorgangFeldId(false) : null;

        return $feld ? ['custom_field_query' => (string) json_encode([$feld, 'exact', $bezug->getId()])] : null;
    }

    /**
     * Wörter einer Suche für die Fundstelle (ohne Platzhalter, Anführungszeichen und AND/OR/NOT).
     *
     * @return list<string>
     */
    public static function suchwoerter(string $q): array
    {
        return array_values(array_filter(array_map(fn ($w) => trim($w, '*"?.,;()'), explode(' ', self::abfrage($q))),
            fn ($w) => mb_strlen($w) >= 2 && !in_array($w, ['AND', 'OR', 'NOT'], true)));
    }

    /**
     * Suche in Wortteilen: der Suchindex findet sonst nur ganze Wörter („Zuzahlung“ nicht in „Zuzahlungsbefreiung“) –
     * darum ein Sternchen an jedes Wort. Wer selbst Anführungszeichen, Platzhalter oder AND/OR/NOT nutzt, bekommt die
     * Eingabe unverändert.
     */
    public static function abfrage(string $q): string
    {
        $q = trim((string) preg_replace('/\s+/u', ' ', $q));

        if (preg_match('/["*?:()]|\b(AND|OR|NOT)\b/u', $q)) {
            return $q;
        }

        return implode(' ', array_map(fn ($w) => rtrim($w, '.,;') . '*', array_filter(explode(' ', $q), fn ($w) => rtrim($w, '.,;') !== '')));
    }

    /** Ausschnitt selbst aus dem erkannten Text, wenn paperless keinen liefert (bei Suchen mit Sternchen); auch fürs Archiv */
    public function auszugLaden(int $id, array $woerter): string
    {
        try {
            return self::auszugAus((string) ($this->client->json('GET', "documents/$id/", ['fields' => 'content'])['content'] ?? ''), $woerter);
        } catch (Error) {
            return '';
        }
    }

    /**
     * Ausschnitt um die erste Fundstelle eines der Wörter (ohne Groß-/Kleinschreibung), Fundstellen markiert.
     *
     * @param list<string> $woerter
     */
    public static function auszugAus(string $text, array $woerter, int $rand = 80): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $pos = null;

        foreach ($woerter as $w) {
            $p = mb_stripos($text, $w);
            $p !== false && ($pos === null || $p < $pos) && $pos = $p;
        }

        if ($pos === null) {
            return '';
        }

        $von = max(0, $pos - $rand);
        $stueck = mb_substr($text, $von, 2 * $rand + 20);
        $html = htmlspecialchars($stueck, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $muster = implode('|', array_map(fn ($w) => preg_quote(htmlspecialchars($w, ENT_QUOTES, 'UTF-8'), '/'), $woerter));

        return ($von > 0 ? '… ' : '') . preg_replace("/($muster)/iu", '<mark>$1</mark>', $html)
            . ($von + mb_strlen($stueck) < mb_strlen($text) ? ' …' : '');
    }

    /** Textausschnitt aus paperless: alles maskiert, nur die Treffer als <mark>; Zeilenumbrüche zusammengefasst */
    public static function ausschnitt(?string $html): string
    {
        $text = htmlspecialchars(trim((string) preg_replace('/\s+/u', ' ', (string) $html)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return (string) preg_replace('/&lt;span class=&quot;match&quot;&gt;(.*?)&lt;\/span&gt;/u', '<mark>$1</mark>', $text);
    }
}
