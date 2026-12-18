<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Archiv;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Dokumente\Volltext;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Paperless\Kennzeichen;
use Espo\Modules\Betreuung\Tools\Posteingang\Zugriff;
use Espo\ORM\EntityManager;

/**
 * Archiv im CRM (Wunsch des Nutzers, 18.12.2026): Suchen, Ansehen und Bearbeiten der Dokumente in paperless, ohne die
 * Oberfläche von paperless. Gesucht wird mit der Suchmaschine von paperless (Volltext, Wortformen, Suchsyntax wie
 * "…", AND/OR/NOT, tag:, korrespondent:) über dessen versionierte Schnittstelle (Client, API-Version 10) – ein
 * paperless-Update ändert die Seite nicht; ändert paperless die Schnittstelle, betrifft das nur den Client
 * (Schnittstellentest archiv-test). Zu sehen ist, was der Benutzer im CRM sehen darf: Dokumente seiner lesbaren
 * Personen, im Posteingang noch nicht zugeordnete (wie im Posteingang); Administratoren alles, auch ohne Person.
 */
class Archiv
{
    public const SEITE = 50;
    /** Größte Datei beim Hochladen (Base64 im Aufruf; PHP nimmt höchstens 50 MB je Aufruf an) */
    private const HOCHLADEN_HOECHSTENS = 30 * 1024 * 1024;
    /** Notizen aus dem Büro enden mit dem Namen des Nutzers */
    private const NOTIZ_VON = "\n\n— ";

    /** Sortierung der Oberfläche → ordering von paperless (Treffergüte: ohne ordering bei einer Suche) */
    private const SORTIERUNG = ['datum' => '-created', 'datumAlt' => 'created', 'titel' => 'title', 'korrespondent' => 'correspondent__name',
        'hinzugefuegt' => '-added'];

    /** Tag-Nummer von Kennzeichen::ABLAGE_TAG je Aufruf, false = gibt es nicht */
    private int|false|null $ablage = null;

    public function __construct(
        private Client $client,
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
        private Zugriff $zugriff,
        private Kennzeichen $kennzeichen,
        private Volltext $volltext,
    ) {}

    /** @throws Forbidden */
    public function pruefen(): void
    {
        if (!$this->acl->checkScope('Betreuter', Acl\Table::ACTION_READ) || !$this->acl->checkScope('Document', Acl\Table::ACTION_READ)) {
            throw new Forbidden('Kein Zugriff auf das Archiv.');
        }
    }

    /**
     * Auswahllisten: Korrespondenten, Dokumenttypen, Tags (ohne Personen-Tags), lesbare Personen.
     *
     * @return array<string, mixed>
     * @throws Error
     */
    public function stammdaten(): array
    {
        $this->pruefen();
        $personen = $this->lesbarePersonen();
        $personTags = array_flip(array_map(fn ($p) => $p['tag'], $personen));
        $namen = fn (string $pfad) => array_map(fn ($x) => ['id' => (int) $x['id'], 'name' => (string) $x['name']],
            $this->client->all($pfad, ['fields' => 'id,name']));

        return [
            'enabled' => $this->client->isEnabled(),
            'korrespondenten' => $namen('correspondents/'),
            'typen' => $namen('document_types/'),
            // ohne Personen-Tags (eigene Auswahl) und ohne das interne Kennzeichen „vom Büro abgelegt“
            'tags' => array_values(array_filter($namen('tags/'), fn ($t) => !isset($personTags[$t['id']]) && $t['name'] !== Kennzeichen::ABLAGE_TAG)),
            'personen' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name']], array_values($personen)),
            'admin' => $this->user->isAdmin(),
            'paperlessUrl' => $this->client->getPublicUrl(),
        ];
    }

    /**
     * @param array{q?: string, person?: string, ohnePerson?: bool, korrespondent?: int, typ?: int, tags?: list<int>,
     *     von?: string, bis?: string, sortierung?: string, aehnlich?: int, seite?: int} $f
     * @return array{anzahl: int, seite: int, seiten: int, liste: list<array<string, mixed>>}
     * @throws Error
     * @throws Forbidden
     */
    public function suche(array $f): array
    {
        $this->pruefen();
        $personen = $this->lesbarePersonen();
        $seite = max(1, (int) ($f['seite'] ?? 1));
        $query = self::abfrage($f, $personen, $this->user->isAdmin() ? null : $this->erlaubteTags($personen));

        if ($query === null) {
            return ['anzahl' => 0, 'seite' => 1, 'seiten' => 0, 'liste' => []];
        }

        $antwort = $this->client->json('GET', 'documents/', $query + ['page' => $seite, 'page_size' => self::SEITE,
            'fields' => 'id,title,created,correspondent,document_type,tags,__search_hit__']);
        $treffer = $antwort['results'] ?? [];
        $namen = $this->namen();
        $jeTag = array_column(array_map(fn ($p) => ['tag' => $p['tag'], 'p' => ['id' => $p['id'], 'name' => $p['name']]], $personen), 'p', 'tag');
        $crm = $this->crmDokumente(array_map(fn ($d) => (int) $d['id'], $treffer));

        $liste = array_map(fn ($d) => [
            'id' => (int) $d['id'],
            'titel' => (string) ($d['title'] ?? ''),
            'datum' => substr((string) ($d['created'] ?? ''), 0, 10),
            'korrespondent' => $namen['korrespondenten'][(int) ($d['correspondent'] ?? 0)] ?? '',
            'typ' => $namen['typen'][(int) ($d['document_type'] ?? 0)] ?? '',
            'personen' => array_values(array_filter(array_map(fn ($t) => $jeTag[(int) $t] ?? null, $d['tags'] ?? []))),
            'tags' => array_values(array_filter(array_map(fn ($t) => isset($jeTag[(int) $t]) ? null : ($namen['tags'][(int) $t] ?? null), $d['tags'] ?? []),
                fn ($n) => $n !== null && $n !== Kennzeichen::ABLAGE_TAG)),
            'stelle' => Volltext::ausschnitt($d['__search_hit__']['highlights'] ?? null),
            'crmId' => $crm[(int) $d['id']] ?? null,
        ], $treffer);

        // Ohne Ausschnitt aus dem Suchindex (Suche mit Wortteilen): aus dem Text laden – je Seite nur für die ersten
        $woerter = trim((string) ($f['q'] ?? '')) !== '' ? Volltext::suchwoerter((string) $f['q']) : [];
        $nachladen = 10;

        foreach ($liste as &$e) {
            $e['stelle'] === '' && $woerter && $nachladen-- > 0 && $e['stelle'] = $this->volltext->auszugLaden($e['id'], $woerter);
        }
        unset($e);

        $anzahl = (int) ($antwort['count'] ?? count($liste));

        return ['anzahl' => $anzahl, 'seite' => $seite, 'seiten' => (int) ceil($anzahl / self::SEITE), 'liste' => $liste];
    }

    /**
     * Filter der Oberfläche → Abfrage an paperless; null: kann nichts finden (Person nicht lesbar, keine erlaubten Tags).
     *
     * @param array<string, mixed> $f
     * @param array<string, array{id: string, name: string, tag: int}> $personen lesbare Personen (Id → …)
     * @param ?list<int> $erlaubt Tags, von denen ein Dokument einen tragen muss (null: Administrator, alles)
     * @return ?array<string, string|int>
     */
    public static function abfrage(array $f, array $personen, ?array $erlaubt): ?array
    {
        $q = [];
        $alle = array_values(array_filter(array_map('intval', (array) ($f['tags'] ?? []))));

        if (trim((string) ($f['q'] ?? '')) !== '') {
            $q['query'] = Volltext::abfrage(mb_substr(trim((string) $f['q']), 0, 300));
        }

        if (!empty($f['aehnlich'])) {
            $q['more_like_id'] = (int) $f['aehnlich'];
        }

        if (!empty($f['person'])) {
            if (!isset($personen[$f['person']])) {
                return null;
            }
            $alle[] = $personen[$f['person']]['tag'];
        }

        if (!empty($f['ohnePerson'])) {
            // nur Administratoren sehen Dokumente ohne Person (außer im Posteingang)
            if ($erlaubt !== null) {
                return null;
            }
            $ohne = array_values(array_map(fn ($p) => $p['tag'], $personen));
            $ohne && $q['tags__id__none'] = implode(',', $ohne);
        }

        $alle && $q['tags__id__all'] = implode(',', array_unique($alle));

        if ($erlaubt !== null) {
            if (!$erlaubt) {
                return null;
            }
            $q['tags__id__in'] = implode(',', $erlaubt);
        }

        !empty($f['korrespondent']) && $q['correspondent__id'] = (int) $f['korrespondent'];
        !empty($f['typ']) && $q['document_type__id'] = (int) $f['typ'];

        foreach (['von' => 'created__date__gte', 'bis' => 'created__date__lte'] as $feld => $filter) {
            if (!empty($f[$feld])) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f[$feld])) {
                    return null;
                }
                $q[$filter] = (string) $f[$feld];
            }
        }

        // Treffergüte nur bei einer Suche; sonst neueste zuerst
        $sort = (string) ($f['sortierung'] ?? '');
        $sucht = isset($q['query']) || isset($q['more_like_id']);
        if (isset(self::SORTIERUNG[$sort]) && !($sort === 'relevanz')) {
            $q['ordering'] = self::SORTIERUNG[$sort];
        } elseif (!$sucht) {
            $q['ordering'] = '-created';
        }

        return $q;
    }

    /**
     * Ein Dokument mit allem, was die Seite zum Ansehen und Bearbeiten braucht.
     *
     * @return array<string, mixed>
     * @throws Error
     * @throws Forbidden
     */
    public function dokument(int $id): array
    {
        $this->pruefen();
        $d = $this->client->json('GET', "documents/$id/", ['fields' => 'id,title,created,correspondent,document_type,tags,custom_fields,'
            . 'original_file_name,page_count,added,versions']);
        $this->zugriff->dokumentPruefen(array_map('intval', $d['tags'] ?? []));
        $personen = $this->lesbarePersonen();
        $jeTag = array_flip(array_map(fn ($p) => $p['tag'], $personen));
        $tagPersonen = array_values(array_filter($personen, fn ($p) => in_array($p['tag'], array_map('intval', $d['tags'] ?? []), true)));
        $feld = $this->client->isEnabled() ? $this->kennzeichen->vorgangFeldId(false) : null;
        $vorgangId = null;

        foreach ($d['custom_fields'] ?? [] as $cf) {
            (int) $cf['field'] === $feld && $vorgangId = (string) ($cf['value'] ?? '') ?: null;
        }

        $vorgang = $vorgangId ? $this->entityManager->getEntityById('Case', $vorgangId) : null;
        $ablage = $this->ablageTag();

        return [
            'id' => (int) $d['id'],
            'titel' => (string) ($d['title'] ?? ''),
            'datum' => substr((string) ($d['created'] ?? ''), 0, 10),
            'korrespondent' => $d['correspondent'] ? (int) $d['correspondent'] : null,
            'typ' => $d['document_type'] ? (int) $d['document_type'] : null,
            'tags' => array_values(array_filter(array_map('intval', $d['tags'] ?? []), fn ($t) => !isset($jeTag[$t]) && $t !== $ablage)),
            // vom Büro selbst abgelegt (Kennzeichen::ABLAGE_TAG): nicht im Posteingang, keine Frist; bleibt beim Speichern
            'vomBuero' => $ablage !== null && in_array($ablage, array_map('intval', $d['tags'] ?? []), true),
            'personen' => array_map(fn ($p) => $p['id'], $tagPersonen),
            'vorgang' => $vorgang && $this->acl->checkEntityRead($vorgang) ? ['id' => $vorgang->getId(), 'name' => (string) $vorgang->get('name')] : null,
            'datei' => (string) ($d['original_file_name'] ?? ''),
            'seiten' => (int) ($d['page_count'] ?? 0),
            'notizen' => $this->notizenAus($this->client->json('GET', "documents/$id/notes/")),
            // Fassungen, neueste zuerst (paperless: „versions“; neue Fassungen entstehen z. B. beim Bearbeiten in ONLYOFFICE)
            'fassungen' => array_map(fn ($v, $i) => ['id' => (int) $v['id'], 'datum' => substr((string) ($v['added'] ?? ''), 0, 16),
                'label' => (string) ($v['version_label'] ?? ''), 'aktuell' => $i === 0, 'erste' => !empty($v['is_root'])],
                $d['versions'] ?? [], array_keys($d['versions'] ?? [])),
            'crmId' => $this->crmDokumente([(int) $d['id']])[(int) $d['id']] ?? null,
        ];
    }

    /**
     * Angaben speichern: Titel, Datum, Korrespondent, Typ, Tags, Personen (ihre Tags), Vorgang (Zusatzfeld). Tags von
     * Personen, die der Benutzer nicht sieht, bleiben unberührt; das Dokument im CRM übernimmt Titel und Datum.
     *
     * @param array<string, mixed> $w
     * @throws BadRequest
     * @throws Error
     * @throws Forbidden
     */
    public function speichern(int $id, array $w): array
    {
        $this->pruefen();
        $d = $this->client->json('GET', "documents/$id/", ['fields' => 'id,tags,custom_fields']);
        $vorher = array_map('intval', $d['tags'] ?? []);
        $this->zugriff->dokumentPruefen($vorher);

        $titel = trim((string) ($w['titel'] ?? ''));
        $datum = (string) ($w['datum'] ?? '');

        if ($titel === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) {
            throw new BadRequest('Bitte Titel und Datum angeben.');
        }

        $personen = $this->lesbarePersonen();
        $personTags = array_map(fn ($p) => $p['tag'], $personen);
        $alleTags = array_flip(array_map(fn ($t) => (int) $t['id'], $this->client->all('tags/', ['fields' => 'id'])));
        $gewaehlt = array_values(array_unique(array_map(fn ($pid) => $personen[$pid]['tag'] ?? throw new BadRequest('Unbekannte Person.'),
            array_values((array) ($w['personen'] ?? [])))));
        $sachTags = array_values(array_filter(array_map('intval', (array) ($w['tags'] ?? [])), fn ($t) => isset($alleTags[$t])
            && !in_array($t, $personTags, true)));
        // unsichtbare Personen-Tags (anderer Personen) behalten
        $fremd = array_values(array_filter($vorher, fn ($t) => !in_array($t, $personTags, true) && !isset(array_flip($sachTags)[$t])
            && $this->istPersonTag($t)));
        // Kennzeichen „vom Büro abgelegt“ lässt sich hier weder setzen noch entfernen
        $ablage = $this->ablageTag();
        $sachTags = array_values(array_filter($sachTags, fn ($t) => $t !== $ablage));
        $behalten = $ablage !== null && in_array($ablage, $vorher, true) ? [$ablage] : [];
        $tags = array_values(array_unique([...$sachTags, ...$gewaehlt, ...$fremd, ...$behalten]));

        $patch = ['title' => mb_substr($titel, 0, 128), 'created' => $datum, 'tags' => $tags,
            'correspondent' => !empty($w['korrespondent']) ? (int) $w['korrespondent'] : null,
            'document_type' => !empty($w['typ']) ? (int) $w['typ'] : null];

        if (array_key_exists('vorgang', $w)) {
            $feld = $this->kennzeichen->vorgangFeldId();
            $andere = array_values(array_filter($d['custom_fields'] ?? [], fn ($cf) => (int) $cf['field'] !== $feld));

            if (!empty($w['vorgang'])) {
                $case = $this->entityManager->getEntityById('Case', (string) $w['vorgang']);

                if (!$case || !$this->acl->checkEntityRead($case)) {
                    throw new BadRequest('Unbekannter Vorgang.');
                }
                if (!in_array((string) $case->get('betreuterId'), array_keys(array_filter($personen,
                    fn ($p) => in_array($p['tag'], $gewaehlt, true))), true)) {
                    throw new BadRequest('Der Vorgang gehört zu keiner der gewählten Personen.');
                }
                $andere[] = ['field' => $feld, 'value' => $case->getId()];
            }
            $patch['custom_fields'] = $andere;
        }

        $this->client->json('PATCH', "documents/$id/", [], $patch);
        $this->crmNachziehen($id, $patch['title'], $datum);

        return $this->dokument($id);
    }

    /**
     * Notizen am Dokument (paperless „notes“), neueste zuerst. Notizen aus dem Büro tragen den Namen am Ende
     * („— Name“), da paperless nur den Zugang des Büros kennt.
     *
     * @return list<array{id: int, text: string, datum: string, von: string, eigene: bool}>
     */
    public function notizen(int $id): array
    {
        $this->lesbar($id);

        return $this->notizenAus($this->client->json('GET', "documents/$id/notes/"));
    }

    /** @return list<array{id: int, text: string, datum: string, von: string, eigene: bool}> */
    public function notizAnlegen(int $id, string $text): array
    {
        $this->bearbeitbar($id);
        $text = trim($text);

        if ($text === '' || mb_strlen($text) > 5000) {
            throw new BadRequest('Bitte einen Text angeben (höchstens 5000 Zeichen).');
        }

        return $this->notizenAus($this->client->json('POST', "documents/$id/notes/", [],
            ['note' => $text . self::NOTIZ_VON . $this->user->getName()]));
    }

    /** @return list<array{id: int, text: string, datum: string, von: string, eigene: bool}> */
    public function notizLoeschen(int $id, int $notiz): array
    {
        $this->bearbeitbar($id);
        $vorhanden = array_values(array_filter($this->notizen($id), fn ($n) => $n['id'] === $notiz))[0] ?? null;

        if (!$vorhanden) {
            throw new NotFound('Notiz nicht gefunden.');
        }
        if (!$vorhanden['eigene'] && !$this->user->isAdmin()) {
            throw new Forbidden('Nur eigene Notizen lassen sich löschen.');
        }

        return $this->notizenAus($this->client->json('DELETE', "documents/$id/notes/", ['id' => $notiz]));
    }

    /**
     * Verlauf (paperless „history“, Audit-Log) in Worten, neueste zuerst. Technische Felder (Dateiname, Prüfsumme,
     * Inhalt …) entfallen; Personen-Tags, die der Nutzer nicht sehen darf, erscheinen als „andere Person“.
     *
     * @return list<array{datum: string, von: string, text: string}> datum als ISO-Zeitpunkt mit Zone
     */
    public function verlauf(int $id): array
    {
        $this->lesbar($id);
        $namen = $this->namen();
        $personTags = array_column($this->lesbarePersonen(), 'name', 'tag');
        $tagNamen = array_flip(array_map('strval', $namen['tags']));

        $wert = fn (string $art, $v) => $v === null || $v === 'None' || $v === '' ? '–' : match ($art) {
            'korrespondent' => $namen['korrespondenten'][(int) $v] ?? "Nr. $v",
            'typ' => $namen['typen'][(int) $v] ?? "Nr. $v",
            'datum' => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $v, $m) ? "$m[3].$m[2].$m[1]" : (string) $v,
            default => mb_substr((string) $v, 0, 120),
        };
        $tag = function (string $name) use ($tagNamen, $personTags): string {
            $tid = $tagNamen[$name] ?? null;

            return match (true) {
                $name === Kennzeichen::ABLAGE_TAG => 'Kennzeichen „vom Büro abgelegt“',
                $tid !== null && isset($personTags[$tid]) => 'Person ' . $personTags[$tid],
                $tid !== null && $this->istPersonTag($tid) => 'andere Person',
                default => $name,
            };
        };
        $liste = [];

        foreach ($this->client->json('GET', "documents/$id/history/") as $h) {
            $texte = [];

            foreach ((array) ($h['changes'] ?? []) as $feld => $c) {
                // „create“ meint das Dokument (nur der Titel zählt) oder ein neu gesetztes eigenes Feld (Vorgang)
                if ($h['action'] === 'create' && !in_array($feld, ['title', 'custom_fields'], true)) {
                    continue;
                }

                $texte[] = match (true) {
                    $h['action'] === 'create' && $feld === 'title' => 'Angelegt: „' . $wert('', $c[1] ?? '') . '“',
                    $feld === 'title' => 'Titel: „' . $wert('', $c[1] ?? '') . '“',
                    $feld === 'created' => 'Datum: ' . $wert('datum', $c[1] ?? null),
                    $feld === 'correspondent' => 'Korrespondent: ' . $wert('korrespondent', $c[1] ?? null),
                    $feld === 'document_type' => 'Dokumenttyp: ' . $wert('typ', $c[1] ?? null),
                    $feld === 'tags' && is_array($c) && isset($c['objects']) => (($c['operation'] ?? '') === 'delete' ? 'Tag entfernt: ' : 'Tag: ')
                        . implode(', ', array_map(fn ($n) => $tag((string) $n), (array) $c['objects'])),
                    $feld === 'custom_fields' && is_array($c) => $this->vorgangText($c),
                    $feld === 'content' => 'Text neu erkannt',
                    default => null,
                };
            }

            $texte = array_values(array_filter($texte));

            $texte && $liste[] = ['datum' => (string) $h['timestamp'],
                'von' => (string) ($h['actor']['username'] ?? '') ?: 'paperless (Verarbeitung)', 'text' => implode(' · ', $texte)];
        }

        return $liste;
    }

    /**
     * Vorschläge von paperless (Klassifikator und erkannte Daten) für Korrespondent, Dokumenttyp, Tags und Datum,
     * ohne Personen-Tags (die Person wählt der Nutzer).
     *
     * @return array{korrespondenten: list<int>, typen: list<int>, tags: list<int>, daten: list<string>}
     */
    public function vorschlaege(int $id): array
    {
        $this->lesbar($id);
        $v = $this->client->json('GET', "documents/$id/suggestions/");

        return [
            'korrespondenten' => array_map('intval', $v['correspondents'] ?? []),
            'typen' => array_map('intval', $v['document_types'] ?? []),
            'tags' => array_values(array_filter(array_map('intval', $v['tags'] ?? []), fn ($t) => !$this->istPersonTag($t) && $t !== $this->ablageTag())),
            'daten' => array_values(array_filter((array) ($v['dates'] ?? []), fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d)
                && $d >= '1990-01-01' && $d <= date('Y-m-d', strtotime('+1 year')))),
        ];
    }

    /**
     * Datei an paperless (wie der Scan aus Unterwegs). Mit Person bekommt sie deren Tag; den Posteingang-Tag setzt
     * paperless selbst. Ohne Person nur für Administratoren.
     *
     * @return array{aufgabe: string}
     */
    public function hochladen(string $name, string $inhalt, string $person, string $titel): array
    {
        $this->pruefen();
        $daten = base64_decode($inhalt, true);

        if ($daten === false || $daten === '' || strlen($daten) > self::HOCHLADEN_HOECHSTENS) {
            throw new BadRequest('Die Datei ist leer, beschädigt oder größer als 30 MB.');
        }

        $tags = [];

        if ($person !== '') {
            $p = $this->lesbarePersonen()[$person] ?? throw new BadRequest('Unbekannte Person.');
            $tags[] = $p['tag'];
        } elseif (!$this->user->isAdmin()) {
            throw new BadRequest('Bitte eine betreute Person wählen.');
        }

        $datei = trim((string) preg_replace('/[^\pL\pN._ -]+/u', '-', basename($name)), ' -') ?: 'Dokument';
        $felder = array_filter(['title' => mb_substr(trim($titel), 0, 128) ?: null, 'tags' => $tags ?: null], fn ($v) => $v !== null);

        return ['aufgabe' => $this->client->upload('documents/post_document/', $datei, $daten, $felder)];
    }

    /**
     * Wortvorschläge beim Tippen aus dem Suchindex. Nur für Administratoren: der Index enthält Wörter aller
     * Dokumente, auch von Personen, die andere Nutzer nicht sehen dürfen.
     *
     * @return list<string>
     */
    public function woerter(string $q): array
    {
        $this->pruefen();
        $q = trim($q);

        if (!$this->user->isAdmin() || mb_strlen($q) < 2) {
            return [];
        }

        return array_values(array_map('strval', $this->client->json('GET', 'search/autocomplete/', ['term' => $q, 'limit' => 8])));
    }

    /**
     * Dokument des Büros zum Dokument in paperless, um es im Editor (ONLYOFFICE) auszufüllen oder zu kommentieren.
     * Fehlt es (z. B. aus dem Mail-Abruf), wird es mit Personen, Titel und Datum angelegt; die Datei holt der Editor.
     *
     * @return array{dokumentId: string}
     */
    public function editorDokument(int $id): array
    {
        $this->bearbeitbar($id);

        if ($vorhanden = $this->crmDokumente([$id])[$id] ?? null) {
            return ['dokumentId' => $vorhanden];
        }

        $d = $this->dokument($id);

        if (!$d['personen']) {
            throw new BadRequest('Bitte das Dokument zuerst einer betreuten Person zuordnen (Posteingang oder hier im Archiv).');
        }

        $personen = array_values(array_filter(array_map(fn ($pid) => $this->entityManager->getEntityById('Betreuter', $pid), $d['personen'])));
        $doc = $this->entityManager->getNewEntity('Document');
        $doc->set([
            'name' => $d['titel'],
            'status' => 'Active',
            'paperlessId' => $id,
            'betreuteIds' => array_map(fn ($p) => $p->getId(), $personen),
            'vorgangId' => $d['vorgang']['id'] ?? null,
            'dokumentDatum' => $d['datum'],
            'assignedUserId' => $this->user->getId(),
            'teamsIds' => array_values(array_unique(array_merge(...array_map(fn ($p) => $p->getLinkMultipleIdList('teams'), $personen)))),
        ]);
        // Angaben stammen aus paperless – nicht zurückschreiben
        $this->entityManager->saveEntity($doc, [\Espo\Modules\Betreuung\Tools\Paperless\DokumenttypAbgleich::OPTION => true]);

        return ['dokumentId' => $doc->getId()];
    }

    /** Lesbar nach Tags (Person oder Posteingang), sonst Forbidden */
    private function lesbar(int $id): void
    {
        $this->pruefen();
        $d = $this->client->json('GET', "documents/$id/", ['fields' => 'id,tags']);
        $this->zugriff->dokumentPruefen(array_map('intval', $d['tags'] ?? []));
    }

    /** Wie lesbar, dazu Recht zum Bearbeiten von Dokumenten im CRM */
    private function bearbeitbar(int $id): void
    {
        $this->lesbar($id);

        if (!$this->acl->checkScope('Document', Acl\Table::ACTION_EDIT)) {
            throw new Forbidden('Kein Recht zum Bearbeiten von Dokumenten.');
        }
    }

    /** @return list<array{id: int, text: string, datum: string, von: string, eigene: bool}> */
    private function notizenAus(array $roh): array
    {
        $liste = array_map(function ($n) {
            $text = (string) ($n['note'] ?? '');
            $von = (string) ($n['user']['username'] ?? '');
            $pos = mb_strrpos($text, self::NOTIZ_VON);

            if ($pos !== false) {
                $von = mb_substr($text, $pos + mb_strlen(self::NOTIZ_VON));
                $text = mb_substr($text, 0, $pos);
            }

            return ['id' => (int) $n['id'], 'text' => $text, 'datum' => (string) ($n['created'] ?? ''),
                'von' => $von, 'eigene' => $pos !== false && $von === $this->user->getName()];
        }, $roh);
        usort($liste, fn ($a, $b) => strcmp($b['datum'], $a['datum']));

        return $liste;
    }

    private function vorgangText(array $c): ?string
    {
        if (($c['field'] ?? '') !== Kennzeichen::VORGANG_FELD) {
            return null;
        }

        $case = $c['value'] ? $this->entityManager->getEntityById('Case', (string) $c['value']) : null;

        return 'Vorgang: ' . ($case && $this->acl->checkEntityRead($case) ? (string) $case->get('name') : ($c['value'] ? 'anderer Vorgang' : '–'));
    }

    /** Adresse eines Dokuments im Archiv des CRM (für Links in Aufgaben und Beschreibungen) */
    public static function adresse(string $siteUrl, int $id): string
    {
        return rtrim($siteUrl, '/') . "/#BetreuungArchiv/index/id=$id";
    }

    /**
     * Dokumente im CRM zu paperless-Nummern (nur lesbare).
     *
     * @param list<int> $nummern
     * @return array<int, string>
     */
    private function crmDokumente(array $nummern): array
    {
        $map = [];

        foreach ($nummern ? $this->entityManager->getRDBRepository('Document')->where(['paperlessId' => $nummern])->find() : [] as $doc) {
            $this->acl->checkEntityRead($doc) && $map[(int) $doc->get('paperlessId')] = $doc->getId();
        }

        return $map;
    }

    /** Titel und Datum des Dokuments im CRM wie in paperless (dort ist es zum Bearbeiten in der Akte zu sehen) */
    private function crmNachziehen(int $nummer, string $titel, string $datum): void
    {
        foreach ($this->entityManager->getRDBRepository('Document')->where(['paperlessId' => $nummer])->find() as $doc) {
            if ($this->acl->checkEntityEdit($doc) && ($doc->get('name') !== $titel || $doc->get('dokumentDatum') !== $datum)) {
                $doc->set(['name' => $titel, 'dokumentDatum' => $datum]);
                $this->entityManager->saveEntity($doc);
            }
        }
    }

    /**
     * Lesbare betreute Personen mit paperless-Tag, nach Name.
     *
     * @return array<string, array{id: string, name: string, tag: int}>
     */
    private function lesbarePersonen(): array
    {
        $liste = [];

        foreach ($this->entityManager->getRDBRepository('Betreuter')->where(['paperlessTagId!=' => null])->order('name')->find() as $p) {
            $this->acl->checkEntityRead($p) && $liste[$p->getId()] = ['id' => $p->getId(), 'name' => (string) $p->get('name'),
                'tag' => (int) $p->get('paperlessTagId')];
        }

        return $liste;
    }

    /** @return list<int> Tags, von denen ein sichtbares Dokument einen trägt: Personen und Posteingang */
    private function erlaubteTags(array $personen): array
    {
        $tags = array_map(fn ($p) => $p['tag'], array_values($personen));
        $this->acl->checkScope(Zugriff::SCOPE) && $tags = [...$tags, ...$this->kennzeichen->inboxTagIds()];

        return array_values(array_unique($tags));
    }

    /** Tag „vom Büro abgelegt“ (Kennzeichen::ABLAGE_TAG), null solange es ihn in paperless nicht gibt */
    private function ablageTag(): ?int
    {
        $this->ablage ??= $this->client->tagId(Kennzeichen::ABLAGE_TAG) ?? false;

        return $this->ablage ?: null;
    }

    private function istPersonTag(int $tag): bool
    {
        return (bool) $this->entityManager->getRDBRepository('Betreuter')->where(['paperlessTagId' => $tag])->count();
    }

    /** @return array{korrespondenten: array<int, string>, typen: array<int, string>, tags: array<int, string>} */
    private function namen(): array
    {
        $map = fn (string $pfad) => array_column($this->client->all($pfad, ['fields' => 'id,name']), 'name', 'id');

        return ['korrespondenten' => $map('correspondents/'), 'typen' => $map('document_types/'), 'tags' => $map('tags/')];
    }
}
