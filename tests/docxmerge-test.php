<?php
/*
 * Tests für das Einsetzen von Platzhaltern in Word-Vorlagen. Aufruf: php tests/docxmerge-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/../src/files/custom/Espo/Modules/Betreuung/Tools/Onlyoffice/DocxMerge.php';
require __DIR__ . '/../src/files/custom/Espo/Modules/Betreuung/Tools/Onlyoffice/Jwt.php';

use Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge;
use Espo\Modules\Betreuung\Tools\Onlyoffice\Jwt;

$m = new DocxMerge();
$fail = 0;

function check(string $label, mixed $got, mixed $expected): void
{
    global $fail;
    $ok = $got === $expected;
    $fail += $ok ? 0 : 1;
    printf("%s %-52s%s\n", $ok ? '✓' : '✗', $label, $ok ? '' : "\n    erhalten: " . var_export($got, true) . "\n    erwartet: " . var_export($expected, true));
}

check('Einfacher Platzhalter', $m->ersetze('<w:t>Hallo {{name}}!</w:t>', ['name' => 'Erika']), '<w:t>Hallo Erika!</w:t>');
check('Leerzeichen im Platzhalter', $m->ersetze('<w:t>{{ name }}</w:t>', ['name' => 'X']), '<w:t>X</w:t>');
check('Von Word in Runs zerlegt', $m->ersetze('<w:r><w:t>{{betreu</w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>ter.name}}</w:t></w:r>', ['betreuter.name' => 'Erika Muster']),
    '<w:r><w:t>Erika Muster</w:t></w:r>');
check('Klammern einzeln zerlegt', $m->ersetze('<w:t>{</w:t><w:t>{datum}</w:t><w:t>}</w:t>', ['datum' => '29.11.2026']), '<w:t>29.11.2026</w:t>');
check('Sonderzeichen werden XML-sicher', $m->ersetze('<w:t>{{n}}</w:t>', ['n' => 'Müller & Söhne <GmbH>']), '<w:t>Müller &amp; Söhne &lt;GmbH&gt;</w:t>');
check('Zeilenumbruch wird <w:br/>', $m->ersetze('<w:t>{{a}}</w:t>', ['a' => "Zeile 1\nZeile 2"]),
    '<w:t>Zeile 1</w:t><w:br/><w:t xml:space="preserve">Zeile 2</w:t>');
check('Unbekannter Platzhalter bleibt stehen', $m->ersetze('<w:t>{{unbekannt}}</w:t>', []), '<w:t>{{unbekannt}}</w:t>');
check('Leerer Wert ergibt leeren Text', $m->ersetze('<w:t>[{{x}}]</w:t>', ['x' => null]), '<w:t>[]</w:t>');

// Tabellenzeilen wiederholen: eine Zeile mit {{liste.feld}} je Eintrag, Formeln und Summen über Platzhalter
$zeile = '<w:tr><w:tc><w:p><w:r><w:t>{{ein.name}}</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>{{ein.</w:t></w:r><w:r><w:t>betrag}}</w:t></w:r></w:p></w:tc></w:tr>';
$tabelle = '<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Kopf</w:t></w:r></w:p></w:tc></w:tr>' . $zeile
    . '<w:tr><w:tc><w:p><w:r><w:instrText> =SUM(B2:B{{ein.letzteZeile}}) </w:instrText></w:r><w:r><w:t>{{ein.summe}}</w:t></w:r></w:p></w:tc></w:tr></w:tbl>';
$werte = ['ein' => [['name' => 'Rente', 'betrag' => '1.234,56'], ['name' => 'Wohngeld & Co.', 'betrag' => '100,00']],
    'ein.letzteZeile' => 3, 'ein.summe' => '1.334,56'];
$neu = $m->ersetze($tabelle, $werte);
check('Zeile je Eintrag', substr_count($neu, '<w:tr>'), 4);
check('Werte der Einträge', preg_match('#Rente.*1\.234,56.*Wohngeld &amp; Co\..*100,00#s', $neu), 1);
check('Formelbereich angepasst', str_contains($neu, '=SUM(B2:B3)'), true);
check('Summe eingesetzt', str_contains($neu, '1.334,56'), true);
check('Leere Liste: Zeile entfällt', substr_count($m->ersetze($tabelle, ['ein' => [], 'ein.letzteZeile' => 1, 'ein.summe' => '0,00']), '<w:tr>'), 2);
check('Zeile ohne Listen-Platzhalter bleibt', $m->ersetze('<w:tr><w:tc><w:p><w:r><w:t>{{x}}</w:t></w:r></w:p></w:tc></w:tr>', ['x' => 'a']),
    '<w:tr><w:tc><w:p><w:r><w:t>a</w:t></w:r></w:p></w:tc></w:tr>');
check('Listenname mit Punkt', substr_count($m->ersetze('<w:tbl><w:tr><w:tc><w:p><w:r><w:t>{{merkmale.wohnen.merkmal}}: {{merkmale.wohnen.istStand}}</w:t></w:r></w:p></w:tc></w:tr></w:tbl>',
    ['merkmale.wohnen' => [['merkmal' => 'Miete', 'istStand' => 'Rückstand'], ['merkmal' => 'Schlüssel', 'istStand' => '']],
     'merkmale.wohnen.text' => 'x']), 'Miete: Rückstand') + substr_count($m->ersetze('<w:tbl><w:tr><w:tc><w:p><w:r><w:t>{{merkmale.wohnen.merkmal}}</w:t></w:r></w:p></w:tc></w:tr></w:tbl>',
    ['merkmale.wohnen' => [['merkmal' => 'Miete'], ['merkmal' => 'Schlüssel']]]), '<w:tr>'), 3);

// Ganze Vorlage
$docx = file_get_contents(__DIR__ . '/../src/scripts/briefvorlage-standard.docx');
$werte = ['absender.name' => 'Max Mustermann', 'empfaenger.anschrift' => "Amtsgericht Rheine\nSalzbergener Straße 29\n48431 Rheine",
    'betreuter.name' => 'Erika Muster', 'datum' => '29.11.2026', 'betreff' => 'Antrag'];
$out = $m->merge($docx, $werte);
$zip = new ZipArchive();
$tmp = tempnam(sys_get_temp_dir(), 't'); file_put_contents($tmp, $out); $zip->open($tmp);
$xml = $zip->getFromName('word/document.xml'); $zip->close(); unlink($tmp);
check('Vorlage: Empfänger eingesetzt', str_contains($xml, 'Salzbergener Straße 29'), true);
check('Vorlage: Ergebnis ist gültiges XML', (new DOMDocument())->loadXML($xml), true);
check('Vorlage: nicht gesetzte Felder bleiben sichtbar', str_contains($xml, '{{betreuter.aktenzeichen}}'), true);

// Vorlage mit Makros (.docm) und Word-Vorlage (.dotm): Ergebnis ist eine .docx ohne Makros
$tmp = tempnam(sys_get_temp_dir(), 't'); file_put_contents($tmp, $docx); $zip->open($tmp);
$zip->addFromString('[Content_Types].xml', str_replace(
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml',
    'application/vnd.ms-word.template.macroEnabledTemplate.main+xml',
    str_replace('</Types>', '<Default Extension="bin" ContentType="application/vnd.ms-office.vbaProject"/></Types>', $zip->getFromName('[Content_Types].xml'))));
$zip->addFromString('word/_rels/document.xml.rels', str_replace('</Relationships>',
    '<Relationship Id="rIdVba" Type="http://schemas.microsoft.com/office/2006/relationships/vbaProject" Target="vbaProject.bin"/></Relationships>',
    $zip->getFromName('word/_rels/document.xml.rels')));
$zip->addFromString('word/vbaProject.bin', 'MAKRO');
$zip->addFromString('word/_rels/vbaProject.bin.rels', '<Relationships/>');
$zip->close(); $docm = file_get_contents($tmp); unlink($tmp);
$out = $m->merge($docm, $werte);
$tmp = tempnam(sys_get_temp_dir(), 't'); file_put_contents($tmp, $out); $zip->open($tmp);
$typen = $zip->getFromName('[Content_Types].xml');
check('Makrovorlage: Platzhalter eingesetzt', str_contains($zip->getFromName('word/document.xml'), 'Salzbergener Straße 29'), true);
check('Makrovorlage: Makros entfernt', [$zip->locateName('word/vbaProject.bin'), $zip->locateName('word/_rels/vbaProject.bin.rels')], [false, false]);
check('Makrovorlage: Haupttyp ist .docx', str_contains($typen, 'wordprocessingml.document.main+xml') && !str_contains($typen, 'macroEnabled') && !str_contains($typen, 'vbaProject'), true);
check('Makrovorlage: kein Verweis auf Makros', str_contains($zip->getFromName('word/_rels/document.xml.rels'), 'vbaProject'), false);
check('Makrovorlage: Typen gültiges XML', (new DOMDocument())->loadXML($typen), true);
$zip->close(); unlink($tmp);

// JWT (HS256)
$jwt = new Jwt();
$t = $jwt->encode(['a' => 1, 'url' => 'http://x/y'], 'geheim');
check('JWT: gültiger Token wird gelesen', $jwt->decode($t, 'geheim'), ['a' => 1, 'url' => 'http://x/y']);
check('JWT: falsches Geheimnis abgelehnt', $jwt->decode($t, 'anders'), null);
check('JWT: veränderter Inhalt abgelehnt', $jwt->decode(preg_replace('/\.[^.]+\./', '.' . rtrim(strtr(base64_encode('{"a":2}'), '+/', '-_'), '=') . '.', $t), 'geheim'), null);
check('JWT: abgelaufen abgelehnt', $jwt->decode($jwt->encode(['exp' => time() - 10], 'g'), 'g'), null);
// Referenzwert (jwt.io, HS256, Geheimnis "secret")
check('JWT: kompatibel zu Standard-HS256', $jwt->decode('eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIiwibmFtZSI6IkpvaG4gRG9lIiwiaWF0IjoxNTE2MjM5MDIyfQ.SflKxwRJSMeKKF2QT4fwpMeJf36POk6yJV_adQssw5c', 'your-256-bit-secret'),
    ['sub' => '1234567890', 'name' => 'John Doe', 'iat' => 1516239022]);

// Bedingte Textbausteine (2c.4)
$p = fn (string $t) => '<w:p><w:r><w:t>' . $t . '</w:t></w:r></w:p>';
check('wenn: wahr behält den Text', $m->ersetze('<w:t>A{{#wenn x}} B{{/wenn}} C</w:t>', ['x' => 'ja']), '<w:t>A B C</w:t>');
check('wenn: leer entfernt den Text', $m->ersetze('<w:t>A{{#wenn x}} B{{/wenn}} C</w:t>', ['x' => '']), '<w:t>A C</w:t>');
check('wenn: „nein“ und „0“ gelten als falsch', [$m->ersetze('<w:t>{{#wenn x}}B{{/wenn}}</w:t>', ['x' => 'nein']),
    $m->ersetze('<w:t>{{#wenn x}}B{{/wenn}}</w:t>', ['x' => '0'])], ['<w:t></w:t>', '<w:t></w:t>']);
check('wenn: unbekannter Platzhalter ist falsch', $m->ersetze('<w:t>{{#wenn fehlt}}B{{/wenn}}</w:t>', []), '<w:t></w:t>');
check('wennnicht', $m->ersetze('<w:t>{{#wennnicht x}}keine Angabe{{/wennnicht}}</w:t>', ['x' => '']), '<w:t>keine Angabe</w:t>');
check('sonst', [$m->ersetze('<w:t>{{#wenn x}}ja{{sonst}}nein{{/wenn}}</w:t>', ['x' => '1']),
    $m->ersetze('<w:t>{{#wenn x}}ja{{sonst}}nein{{/wenn}}</w:t>', ['x' => ''])], ['<w:t>ja</w:t>', '<w:t>nein</w:t>']);
check('Vergleich Zahl', [$m->ersetze('<w:t>{{#wenn pg >= 3}}hoch{{/wenn}}</w:t>', ['pg' => '3']),
    $m->ersetze('<w:t>{{#wenn pg >= 3}}hoch{{/wenn}}</w:t>', ['pg' => '2'])], ['<w:t>hoch</w:t>', '<w:t></w:t>']);
check('Vergleich deutscher Betrag', $m->ersetze('<w:t>{{#wenn s > 1000}}über{{/wenn}}</w:t>', ['s' => '1.250,00']), '<w:t>über</w:t>');
check('Vergleich Text', [$m->ersetze('<w:t>{{#wenn v = "Mittellos (Staatskasse)"}}Staatskasse{{/wenn}}</w:t>', ['v' => 'Mittellos (Staatskasse)']),
    $m->ersetze('<w:t>{{#wenn v != "Mittellos (Staatskasse)"}}selbst{{/wenn}}</w:t>', ['v' => 'Mittellos (Staatskasse)'])], ['<w:t>Staatskasse</w:t>', '<w:t></w:t>']);
check('Platzhalter im Block', $m->ersetze('<w:t>{{#wenn x}}Hallo {{name}}{{/wenn}}</w:t>', ['x' => 'ja', 'name' => 'Erika']), '<w:t>Hallo Erika</w:t>');
check('verschachtelt', $m->ersetze('<w:t>{{#wenn a}}A{{#wenn b}}B{{/wenn}}{{/wenn}}</w:t>', ['a' => 'ja', 'b' => '']), '<w:t>A</w:t>');
check('Liste: nicht leer ist wahr', $m->ersetze('<w:t>{{#wenn l}}da{{/wenn}}</w:t>', ['l' => [['a' => 1]]]), '<w:t>da</w:t>');
check('Marken von Word in Runs zerlegt', $m->ersetze('<w:r><w:t>{{#we</w:t></w:r><w:r><w:t>nn x}}B{{/wenn}}</w:t></w:r>', ['x' => '']),
    '<w:r><w:t></w:t></w:r>');
check('Marken als eigene Absätze: falsch entfernt alle Absätze', $m->ersetze($p('Vor') . $p('{{#wenn x}}') . $p('Satz 1') . $p('Satz 2') . $p('{{/wenn}}') . $p('Nach'), ['x' => '']),
    $p('Vor') . $p('Nach'));
check('Marken als eigene Absätze: wahr entfernt nur die Marken', $m->ersetze($p('{{#wenn x}}') . $p('Satz') . $p('{{/wenn}}'), ['x' => 'ja']), $p('Satz'));
check('Bedingung in Listenzeile mit Listenfeld', $m->ersetze('<w:tr><w:tc><w:p><w:r><w:t>{{l.n}}{{#wenn l.notfall}} (Notfall){{/wenn}}</w:t></w:r></w:p></w:tc></w:tr>',
    ['l' => [['n' => 'A', 'notfall' => 'ja'], ['n' => 'B', 'notfall' => '']]]),
    '<w:tr><w:tc><w:p><w:r><w:t>A (Notfall)</w:t></w:r></w:p></w:tc></w:tr><w:tr><w:tc><w:p><w:r><w:t>B</w:t></w:r></w:p></w:tc></w:tr>');
check('unvollständiger Block bleibt sichtbar', $m->ersetze('<w:t>{{#wenn x}}B</w:t>', ['x' => '']), '<w:t>{{#wenn x}}B</w:t>');


echo $fail ? "\n$fail Fehler\n" : "\nAlle Tests bestanden.\n";exit($fail ? 1 : 0);
