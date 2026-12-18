<?php
/*
 * Tests: Archiv im CRM (Wunsch des Nutzers, 18.12.2026) – Abfrage an paperless aus den Filtern, Rechte (Personen,
 * „ohne Person“ nur für Administratoren) und Schnittstellentest gegen die laufende paperless-Instanz: Felder und
 * Filter, die das Archiv braucht, gibt es noch (nach jedem paperless-Update ausführen). Nur lesend – in paperless
 * wird nichts geändert. Aufruf: php tests/archiv-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\BadRequest;
use Espo\Modules\Betreuung\Tools\Archiv\Archiv;
use Espo\Modules\Betreuung\Tools\Paperless\Client;

$t = EspoTest::start();
$personen = ['p1' => ['id' => 'p1', 'name' => 'Max', 'tag' => 11], 'p2' => ['id' => 'p2', 'name' => 'Erika', 'tag' => 12]];

check('Volltext mit Wortteilen, ohne Sortierung (Treffergüte)', Archiv::abfrage(['q' => 'Zuzahlung'], $personen, null),
    ['query' => 'Zuzahlung*']);
check('Ohne Suche: neueste zuerst', Archiv::abfrage([], $personen, null), ['ordering' => '-created']);
check('Person und Tags: alle müssen passen', Archiv::abfrage(['person' => 'p2', 'tags' => [5, 7]], $personen, null)['tags__id__all'], '5,7,12');
check('Person, die man nicht sieht: nichts', Archiv::abfrage(['person' => 'fremd'], $personen, null), null);
check('Ohne Person: nur für Administratoren', [Archiv::abfrage(['ohnePerson' => true], $personen, null)['tags__id__none'] ?? null,
    Archiv::abfrage(['ohnePerson' => true], $personen, [11, 12])], ['11,12', null]);
check('Kein Administrator: nur Dokumente mit erlaubtem Tag', [Archiv::abfrage([], $personen, [11, 12, 99])['tags__id__in'],
    Archiv::abfrage([], $personen, [])], ['11,12,99', null]);
check('Zeitraum und Sortierung', Archiv::abfrage(['von' => '2026-01-01', 'bis' => '2026-06-30', 'sortierung' => 'titel'], $personen, null),
    ['created__date__gte' => '2026-01-01', 'created__date__lte' => '2026-06-30', 'ordering' => 'title']);
check('Ungültiges Datum: nichts', Archiv::abfrage(['von' => '1.1.2026'], $personen, null), null);
check('Ähnliche Dokumente', Archiv::abfrage(['aehnlich' => 42], $personen, null), ['more_like_id' => 42]);

// Schnittstellentest: paperless ist im Test sonst aus (EspoTest), hier lesend wieder an
$t->em()->getPDO()->exec("UPDATE integration SET enabled = 1 WHERE id = 'Paperless'");
$client = $t->create(Client::class);
$a = $t->create(Archiv::class);
$s = $a->stammdaten();
check('Schnittstelle: Auswahllisten', [$s['enabled'], is_array($s['korrespondenten']), is_array($s['typen']), is_array($s['tags'])],
    [true, true, true, true]);
$r = $a->suche([]);
check('Schnittstelle: Liste mit Feldern', [$r['anzahl'] > 0, array_keys($r['liste'][0] ?? [])],
    [true, ['id', 'titel', 'datum', 'korrespondent', 'typ', 'personen', 'tags', 'stelle', 'crmId']]);
$roh = $client->json('GET', 'documents/', ['query' => 'Bescheid*', 'page_size' => 1,
    'fields' => 'id,title,created,correspondent,document_type,tags,__search_hit__']);
check('Schnittstelle: Volltext liefert Fundstelle (__search_hit__)', isset($roh['results'][0]['__search_hit__']), true);
$mitPerson = array_values(array_filter($r['liste'], fn ($d) => $d['personen']))[0] ?? null;
check('Beispieldokument mit Person gefunden', $mitPerson !== null, true);

if ($mitPerson) {
    $d = $a->dokument($mitPerson['id']);
    check('Schnittstelle: Dokument mit Angaben', [$d['id'], $d['titel'] !== '', (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['datum']),
        $d['personen'] !== []], [$mitPerson['id'], true, true, true]);
    $abgelehnt = false;
    try {
        $a->speichern($mitPerson['id'], ['titel' => '', 'datum' => $d['datum']]);
    } catch (BadRequest) {
        $abgelehnt = true;
    }
    check('Ohne Titel abgelehnt (bevor etwas geschrieben wird)', $abgelehnt, true);
}

$t->ende();
fertig();
