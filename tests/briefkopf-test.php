<?php
/*
 * Tests: Briefkopf und Logo (Plan 2c.7) – Kopf- und Fußzeilen samt Bildern aus einer Briefkopf-Datei ersetzen die der
 * Vorlage; {{absender.logo}} wird zum eingebetteten Bild. Reine Datei-Tests ohne EspoCRM.
 * Aufruf: php tests/briefkopf-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/../src/files/custom/Espo/Modules/Betreuung/Tools/Onlyoffice/DocxBriefkopf.php';
require __DIR__ . '/lib/docx-bau.php';

use Espo\Modules\Betreuung\Tools\Onlyoffice\DocxBriefkopf;

$fail = 0;
function check(string $label, mixed $got, mixed $expected): void
{
    global $fail;
    $ok = $got === $expected;
    $fail += $ok ? 0 : 1;
    echo ($ok ? '✓ ' : '✗ ') . str_pad($label, 58) . ($ok ? '' : json_encode($got, JSON_UNESCAPED_UNICODE) . '  (erwartet ' . json_encode($expected, JSON_UNESCAPED_UNICODE) . ')') . "\n";
}
$wohlgeformt = function (array $teile): array {
    $kaputt = [];
    foreach ($teile as $pfad => $inhalt) {
        if (str_ends_with($pfad, '.xml') || str_ends_with($pfad, '.rels')) {
            libxml_use_internal_errors(true);
            (new DOMDocument())->loadXML($inhalt) || $kaputt[] = $pfad;
        }
    }
    return $kaputt;
};

// Briefkopf-Datei: Kopfzeile mit Bild (Erste Seite + Folgeseiten), Fußzeile
$kopf = docx_bauen([
    '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/></Types>',
    'word/_rels/document.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header2.xml"/>'
        . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/></Relationships>',
    'word/document.xml' => '<?xml version="1.0"?><w:document ' . W_NS . '><w:body><w:p/><w:sectPr><w:headerReference w:type="default" r:id="rId2"/>'
        . '<w:headerReference w:type="first" r:id="rId3"/><w:footerReference w:type="default" r:id="rId4"/><w:pgSz w:w="11906" w:h="16838"/><w:titlePg/></w:sectPr></w:body></w:document>',
    'word/header1.xml' => '<?xml version="1.0"?><w:hdr ' . W_NS . '><w:p><w:r><w:t>Folgeseite {{absender.name}}</w:t></w:r></w:p></w:hdr>',
    'word/header2.xml' => '<?xml version="1.0"?><w:hdr ' . W_NS . '><w:p><w:r><w:t>Erste Seite {{absender.logo}}</w:t></w:r><w:r><w:drawing><a:blip xmlns:a="x" r:embed="rIdBild"/></w:drawing></w:r></w:p></w:hdr>',
    'word/_rels/header2.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rIdBild" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/></Relationships>',
    'word/media/image1.png' => png_klein(),
    'word/footer1.xml' => '<?xml version="1.0"?><w:ftr ' . W_NS . '><w:p><w:r><w:t>{{absender.fusszeile}}</w:t></w:r></w:p></w:ftr>',
]);

$b = new DocxBriefkopf();
$neu = docx_lesen($b->briefkopf(docx_einfach('Text der Vorlage', 'Alter Kopf'), $kopf));
$dok = $neu['word/document.xml'];
check('Text der Vorlage bleibt', str_contains($dok, 'Text der Vorlage'), true);
check('alte Kopfzeile nicht mehr verwiesen', str_contains($neu['word/_rels/document.xml.rels'], 'Target="header1.xml"'), false);
preg_match_all('/<w:(header|footer)Reference w:type="(\w+)" r:id="(\w+)"\/>/', $dok, $ref, PREG_SET_ORDER);
check('neue Verweise: Kopf Folge/Erste, Fuß', array_map(fn ($r) => $r[1] . ':' . $r[2], $ref), ['header:default', 'header:first', 'footer:default']);
check('titlePg übernommen', str_contains($dok, '<w:titlePg/>'), true);
$teil = function (string $rid) use ($neu) {
    preg_match('/Id="' . $rid . '"[^>]*Target="([^"]+)"/', $neu['word/_rels/document.xml.rels'], $m);
    return $m[1] ?? '';
};
$erste = $neu['word/' . $teil($ref[1][3])] ?? '';
check('erste Seite: Kopfzeile aus dem Briefkopf', str_contains($erste, 'Erste Seite {{absender.logo}}'), true);
check('Teilnamen passen zu header/footer\\d*', array_map(fn ($r) => (bool) preg_match('/^(header|footer)\d+\.xml$/', $teil($r[3])), $ref), [true, true, true]);
$relsErste = $neu['word/_rels/' . $teil($ref[1][3]) . '.rels'] ?? '';
preg_match('/Target="([^"]+)"/', $relsErste, $bild);
check('Bild der Kopfzeile mitkopiert', isset($neu['word/' . ($bild[1] ?? 'x')]) && $neu['word/' . $bild[1]] === png_klein(), true);
check('Content-Types für neue Teile und PNG', [substr_count($neu['[Content_Types].xml'], 'header+xml') >= 2, str_contains($neu['[Content_Types].xml'], 'Extension="png"')], [true, true]);
check('alle XML-Teile wohlgeformt', $wohlgeformt($neu), []);

// Vorlage ohne xmlns:r und ohne Kopfzeile (wie der Standardbrief)
$neu2 = docx_lesen($b->briefkopf(docx_einfach('Ohne Kopf', null, false), $kopf));
check('ohne r-Namensraum: ergänzt, wohlgeformt', [str_contains($neu2['word/document.xml'], 'xmlns:r='), $wohlgeformt($neu2)], [true, []]);
check('titlePg vor docGrid (Schema-Reihenfolge)', (bool) preg_match('/<w:titlePg\/>.*<w:docGrid/s', $neu2['word/document.xml']), true);

// Logo
$mitLogo = docx_lesen($b->logo($b->briefkopf(docx_einfach('Brief {{absender.logo}} Ende'), $kopf), png_klein(), 'png'));
check('Logo im Text: Bild statt Platzhalter', [str_contains($mitLogo['word/document.xml'], '{{absender.logo}}'), str_contains($mitLogo['word/document.xml'], '<w:drawing>')], [false, true]);
preg_match('/<w:hdr.*Erste Seite/s', implode('', $mitLogo), $x);
$kopfteile = array_filter($mitLogo, fn ($v, $k) => str_contains($v, 'Erste Seite'), ARRAY_FILTER_USE_BOTH);
check('Logo auch in der Kopfzeile', array_values(array_map(fn ($v) => str_contains($v, '{{absender.logo}}'), $kopfteile)), [false]);
check('Logo-Datei und Verweis', count(array_filter(array_keys($mitLogo), fn ($k) => str_starts_with($k, 'word/media/logo'))), 1);
check('mit Logo wohlgeformt', $wohlgeformt($mitLogo), []);
$ohneLogo = docx_lesen($b->logo(docx_einfach('Brief {{absender.logo}} Ende'), null, null));
check('ohne Logo: Platzhalter verschwindet', str_contains($ohneLogo['word/document.xml'], 'Brief  Ende'), true);

echo $fail ? "\n$fail Fehler\n" : "\nAlle Tests bestanden.\n";
exit($fail ? 1 : 0);
