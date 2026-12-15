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
use Espo\Modules\Betreuung\Tools\Posteingang\Zugriff;
use Espo\Core\Acl;
use Espo\ORM\EntityManager;

/**
 * Volltextsuche auf der Seite Dokumente (Wunsch des Nutzers): sucht im erkannten Text aller Dokumente in paperless
 * (Suchindex mit Wortformen) und liefert je Treffer Titel, Datum, Absender, Typ, einen Textausschnitt mit dem Suchwort,
 * die zugehörige Person und – falls vorhanden – das Dokument im CRM. Nur Treffer, die der Benutzer sehen darf (gleiche
 * Regel wie im Panel Schriftstücke: Person lesbar, oder ohne Person im Posteingang mit Zugriff auf den Posteingang).
 */
class Volltext
{
    private const SEITE = 20;

    public function __construct(
        private Client $client,
        private Zugriff $zugriff,
        private EntityManager $entityManager,
        private Acl $acl,
        private Kennzeichen $kennzeichen,
    ) {}

    /**
     * @return array{enabled: bool, total?: int, seite?: int, liste: list<array<string, mixed>>, paperlessUrl?: string}
     * @throws Error
     */
    public function suche(string $q, int $seite, ?string $scope = null, ?string $id = null): array
    {
        // An Person oder Vorgang (Liste „Dokumente“ dort): nur deren Dokumente; Rechte vor allem anderen prüfen
        $filter = $scope !== null ? $this->bezugFilter($scope, (string) $id) : [];

        if (!$this->client->isEnabled()) {
            return ['enabled' => false, 'liste' => []];
        }

        if ($filter === null) {
            return ['enabled' => true, 'total' => 0, 'seite' => 1, 'liste' => []];
        }

        $q = mb_substr(trim($q), 0, 200);

        if ($q === '') {
            return ['enabled' => true, 'total' => 0, 'seite' => 1, 'liste' => []];
        }

        try {
            $daten = $this->client->json('GET', 'documents/', ['query' => self::abfrage($q), 'page' => max(1, $seite), 'page_size' => self::SEITE,
                'fields' => 'id,title,created,tags,correspondent,document_type,__search_hit__'] + $filter);
        } catch (Error $e) {
            if ($seite > 1 && str_contains($e->getMessage(), 'nicht gefunden')) {
                $daten = ['count' => 0, 'results' => []];
            } else {
                throw $e;
            }
        }

        $korrespondenten = array_column($this->client->all('correspondents/'), 'name', 'id');
        $typen = array_column($this->client->all('document_types/'), 'name', 'id');
        $darfDokumente = $this->acl->checkScope('Document', Acl\Table::ACTION_READ);
        $liste = [];

        $woerter = array_values(array_filter(array_map(fn ($w) => trim($w, '*"?.,;()'), explode(' ', self::abfrage($q))),
            fn ($w) => mb_strlen($w) >= 2 && !in_array($w, ['AND', 'OR', 'NOT'], true)));

        foreach ($daten['results'] ?? [] as $d) {
            try {
                $this->zugriff->dokumentPruefen($d['tags'] ?? []);
            } catch (Forbidden) {
                continue;
            }

            $person = array_values($this->zugriff->personen($d['tags'] ?? []))[0] ?? null;
            $dokument = $darfDokumente ? $this->entityManager->getRDBRepository('Document')->where(['paperlessId' => (int) $d['id']])->findOne() : null;
            $dokument = $dokument && $this->acl->checkEntityRead($dokument) ? $dokument : null;

            $liste[] = [
                'id' => (int) $d['id'],
                'titel' => (string) $d['title'],
                'datum' => substr((string) ($d['created'] ?? ''), 0, 10),
                'absender' => $korrespondenten[$d['correspondent'] ?? 0] ?? null,
                'typ' => $typen[$d['document_type'] ?? 0] ?? null,
                'ausschnitt' => self::ausschnitt($d['__search_hit__']['highlights'] ?? null) ?: $this->auszugLaden((int) $d['id'], $woerter),
                'personId' => $person?->getId(),
                'person' => $person?->get('name'),
                'dokumentId' => $dokument?->getId(),
            ];
        }

        return ['enabled' => true, 'total' => (int) ($daten['count'] ?? count($liste)), 'seite' => max(1, $seite), 'liste' => $liste,
            'paperlessUrl' => $this->client->getPublicUrl()];
    }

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

    /** Ausschnitt selbst aus dem erkannten Text, wenn paperless keinen liefert (bei Suchen mit Sternchen) */
    private function auszugLaden(int $id, array $woerter): string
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
