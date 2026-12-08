<?php
/*
 * Test-Hilfe: kleines ausfüllbares PDF (AcroForm) mit Textfeldern, Kästchen und Auswahlliste – ohne Internet.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

function pdf_formular(): string
{
    $o = [];
    $o[1] = '<< /Type /Catalog /Pages 2 0 R /AcroForm << /Fields [4 0 R 5 0 R 6 0 R 9 0 R] /DA (/Helv 10 Tf 0 g) /DR << /Font << /Helv 10 0 R >> >> >> >>';
    $o[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $o[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Annots [4 0 R 5 0 R 6 0 R 9 0 R] /Resources << /Font << /Helv 10 0 R >> >> /Contents 11 0 R >>';
    $o[4] = '<< /Type /Annot /Subtype /Widget /FT /Tx /T (Vorname) /TU (Vorname der antragstellenden Person) /Rect [100 700 300 720] /DA (/Helv 10 Tf 0 g) /F 4 /P 3 0 R >>';
    $o[5] = '<< /Type /Annot /Subtype /Widget /FT /Tx /T (Anschrift) /Ff 4096 /Rect [100 620 400 680] /DA (/Helv 10 Tf 0 g) /F 4 /P 3 0 R >>';
    $o[6] = '<< /Type /Annot /Subtype /Widget /FT /Btn /T (Eilig) /V /Off /AS /Off /Rect [100 580 115 595] /F 4 /P 3 0 R /AP << /N << /Ja 7 0 R /Off 8 0 R >> >> /MK << /CA (4) >> /DA (/ZaDb 0 Tf 0 g) >>';
    $haken = '0 g 2 2 11 11 re f';
    $o[7] = '<< /Type /XObject /Subtype /Form /BBox [0 0 15 15] /Length ' . strlen($haken) . " >>\nstream\n" . $haken . "\nendstream";
    $o[8] = "<< /Type /XObject /Subtype /Form /BBox [0 0 15 15] /Length 0 >>\nstream\n\nendstream";
    $o[9] = '<< /Type /Annot /Subtype /Widget /FT /Ch /Ff 131072 /T (Antragsart) /Opt [(Erstantrag) (Weiterbewilligung)] /Rect [100 540 300 560] /DA (/Helv 10 Tf 0 g) /F 4 /P 3 0 R >>';
    $o[10] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $inhalt = "BT /Helv 12 Tf 100 750 Td (Testformular) Tj ET";
    $o[11] = '<< /Length ' . strlen($inhalt) . " >>\nstream\n" . $inhalt . "\nendstream";

    $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
    $pos = [];

    foreach ($o as $n => $obj) {
        $pos[$n] = strlen($pdf);
        $pdf .= "$n 0 obj\n$obj\nendobj\n";
    }

    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n";

    foreach ($pos as $p) {
        $pdf .= sprintf("%010d 00000 n \n", $p);
    }

    return $pdf . "trailer\n<< /Size " . (count($o) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
