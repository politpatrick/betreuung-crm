<?php
/*
 * Tests (Plan 27): Dokumentenscan in Unterwegs – aus den bearbeiteten Seitenbildern (JPEG) entsteht ein PDF (A4, eine
 * Seite je Bild, von qpdf geprüft); es geht in den paperless-Posteingang mit Personen-Tag, ohne paperless (wie hier im
 * Test) als Dokument in die Akte. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/scan-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\BadRequest;
use Espo\Modules\Betreuung\Tools\Unterwegs\Scan;
use Espo\Modules\Betreuung\Tools\Unterwegs\ScanPdf;

$t = EspoTest::start();
$em = $t->em();

$jpeg = function (int $b, int $h): string {
    $bild = imagecreatetruecolor($b, $h);
    imagefill($bild, 0, 0, imagecolorallocate($bild, 255, 255, 255));
    imagestring($bild, 5, 10, 10, 'Scan', imagecolorallocate($bild, 0, 0, 0));
    ob_start();
    imagejpeg($bild, null, 80);

    return (string) ob_get_clean();
};

$pdf = ScanPdf::aus([$jpeg(1240, 1754), $jpeg(1754, 1240)]);
$datei = tempnam(sys_get_temp_dir(), 'scan');
file_put_contents($datei, $pdf);
exec('qpdf --check ' . escapeshellarg($datei) . ' 2>&1', $ausgabe, $fehler);
check('PDF: gültig (qpdf), zwei Seiten', [str_starts_with($pdf, '%PDF-'), $fehler, (int) shell_exec('qpdf --show-npages ' . escapeshellarg($datei))],
    [true, 0, 2]);
unlink($datei);

try {
    ScanPdf::aus(['kein Bild']);
    $falsch = 'angenommen';
} catch (BadRequest $e) {
    $falsch = 'abgelehnt';
}
check('Seite ohne JPEG: abgelehnt', $falsch, 'abgelehnt');

$p = $t->person(['lastName' => 'Scan']);
$r = $t->create(Scan::class)->ablegen($p, [base64_encode($jpeg(800, 1131))], 'Brief der Krankenkasse');
$doc = $em->getEntityById('Document', (string) ($r['dokumentId'] ?? ''));
$doc?->loadLinkMultipleField('betreute');
check('ohne paperless: als Dokument in der Akte', [$r['ziel'], str_starts_with((string) $doc?->get('name'), 'Brief der Krankenkasse'),
    $doc?->getLinkMultipleIdList('betreute'), str_ends_with((string) $em->getEntityById('Attachment', (string) $doc?->get('fileId'))?->get('name'), '.pdf')],
    ['akte', true, [$p->getId()], true]);

$t->ende();
fertig();
