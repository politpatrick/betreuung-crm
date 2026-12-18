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
use Espo\Modules\Betreuung\Tools\Paperless\Kennzeichen;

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
check('Kennzeichen „vom Büro abgelegt“ weder in der Tag-Auswahl noch in der Liste',
    [in_array(Kennzeichen::ABLAGE_TAG, array_column($s['tags'], 'name'), true),
        (bool) array_filter($r['liste'], fn ($d) => in_array(Kennzeichen::ABLAGE_TAG, $d['tags'], true))], [false, false]);
$ablageId = $client->tagId(Kennzeichen::ABLAGE_TAG);
$abgelegt = $ablageId ? ($client->json('GET', 'documents/', ['tags__id__all' => $ablageId, 'page_size' => 1, 'fields' => 'id'])['results'][0]['id'] ?? null) : null;
if ($abgelegt) {
    $dA = $a->dokument((int) $abgelegt);
    check('Vom Büro abgelegt: Hinweis statt Tag', [$dA['vomBuero'], in_array($ablageId, $dA['tags'], true)], [true, false]);
}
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

    // Teil 2: Verlauf, Vorschläge, Notizen – lesend; Schreiben nur bis zur Ablehnung ungültiger Eingaben
    $v = $a->verlauf($mitPerson['id']);
    check('Verlauf: Einträge in Worten', [$v !== [], array_keys($v[0] ?? []), (bool) array_filter($v, fn ($e) => str_starts_with($e['text'], 'Angelegt'))],
        [true, ['datum', 'von', 'text'], true]);
    check('Vorschläge: Felder', array_keys($a->vorschlaege($mitPerson['id'])), ['korrespondenten', 'typen', 'tags', 'daten']);
    check('Notizen: Liste', is_array($a->notizen($mitPerson['id'])), true);
    $leer = false;
    try {
        $a->notizAnlegen($mitPerson['id'], '   ');
    } catch (BadRequest) {
        $leer = true;
    }
    check('Leere Notiz abgelehnt', $leer, true);
}

// Im Editor öffnen (Formulare ausfüllen, kommentieren): Dokument des Büros, Datei aus paperless, PDF bearbeitbar
$ohneCrm = array_values(array_filter($r['liste'], fn ($d) => $d['personen'] && !$d['crmId']))[0] ?? null;
$mitCrm = array_values(array_filter($r['liste'], fn ($d) => $d['personen'] && $d['crmId']))[0] ?? null;
if ($ohneCrm) {
    $neuId = $a->editorDokument($ohneCrm['id'])['dokumentId'];
    $neu = $t->em()->getEntityById('Document', $neuId);
    check('Editor: Dokument des Büros angelegt', [(int) $neu->get('paperlessId'), $neu->getLinkMultipleIdList('betreute') !== [],
        $a->editorDokument($ohneCrm['id'])['dokumentId']], [$ohneCrm['id'], true, $neuId]);
}
$oo = $t->em()->getEntityById('Integration', \Espo\Modules\Betreuung\Tools\Onlyoffice\OnlyofficeService::INTEGRATION);
if ($mitCrm && $oo && $oo->get('enabled')) {
    $crm = $t->em()->getEntityById('Document', $mitCrm['crmId']);
    $crm->set(['fileId' => null, 'paperlessDateiId' => null]);
    $t->em()->saveEntity($crm, ['skipHooks' => true]);
    $cfg = $t->create(\Espo\Modules\Betreuung\Tools\Onlyoffice\OnlyofficeService::class)->editor($crm->getId());
    $crm = $t->em()->getEntityById('Document', $crm->getId());
    $att = $t->em()->getEntityById('Attachment', (string) $crm->get('fileId'));
    check('Editor: Datei aus paperless, PDF zum Ausfüllen und Kommentieren', [$cfg->config['documentType'] ?? null,
        $cfg->config['editorConfig']['mode'] ?? null, $cfg->config['document']['permissions']['comment'] ?? null,
        $att && str_starts_with((string) file_get_contents('data/upload/' . $att->getId(), false, null, 0, 4), '%PDF'), $crm->get('fileId') === $crm->get('paperlessDateiId')],
        ['pdf', 'edit', true, true, true]);
    // Datei liegt außerhalb der Datenbank – die Transaktion nimmt sie nicht zurück
    $att && is_file('data/upload/' . $att->getId()) && unlink('data/upload/' . $att->getId());
}

$kaputt = false;
try {
    $a->hochladen('x.pdf', '%%kein base64%%', '', '');
} catch (BadRequest) {
    $kaputt = true;
}
check('Hochladen: beschädigte Datei abgelehnt', $kaputt, true);
check('Wortvorschläge aus dem Suchindex (Administrator)', is_array($a->woerter('Be')), true);
check('Wortvorschläge erst ab zwei Zeichen', $a->woerter('B'), []);

// Notizen aus dem Büro: Name am Ende wird zum Verfasser
$lesen = new ReflectionMethod(Archiv::class, 'notizenAus');
$n = $lesen->invoke($a, [['id' => 3, 'note' => "Rückruf vereinbart\n\n— Erika Muster", 'created' => '2026-12-18T10:00:00Z', 'user' => ['username' => 'admin']],
    ['id' => 4, 'note' => 'aus paperless', 'created' => '2026-12-17T09:00:00Z', 'user' => ['username' => 'admin']]]);
check('Notiz: Verfasser aus dem Büro, neueste zuerst', [[$n[0]['text'], $n[0]['von']], [$n[1]['text'], $n[1]['von'], $n[1]['eigene']]],
    [['Rückruf vereinbart', 'Erika Muster'], ['aus paperless', 'admin', false]]);

$t->ende();
fertig();
