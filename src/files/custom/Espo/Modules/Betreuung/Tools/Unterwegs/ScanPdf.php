<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Unterwegs;

use Espo\Core\Exceptions\BadRequest;

/**
 * PDF aus gescannten Seiten (Plan 27): je JPEG eine A4-Seite (hoch oder quer wie das Bild), das Bild unverändert
 * eingebettet (DCTDecode) und eingepasst. Ohne Bibliothek; Texterkennung macht danach paperless.
 */
class ScanPdf
{
    private const A4 = [595.28, 841.89];

    /**
     * @param list<string> $jpegs
     * @throws BadRequest
     */
    public static function aus(array $jpegs): string
    {
        if (!$jpegs) {
            throw new BadRequest('Keine Seite gescannt.');
        }

        $objekte = [];
        $seiten = [];

        foreach (array_values($jpegs) as $i => $jpeg) {
            $info = @getimagesizefromstring($jpeg);

            if (!$info || $info[2] !== IMAGETYPE_JPEG) {
                throw new BadRequest('Seite ' . ($i + 1) . ' ist kein JPEG-Bild.');
            }

            [$b, $h] = $info;
            [$sb, $sh] = $b > $h ? [self::A4[1], self::A4[0]] : self::A4;
            $faktor = min($sb / $b, $sh / $h);
            [$bb, $bh] = [$b * $faktor, $h * $faktor];
            $farbe = ($info['channels'] ?? 3) === 1 ? '/DeviceGray' : (($info['channels'] ?? 3) === 4 ? '/DeviceCMYK' : '/DeviceRGB');
            $nr = 3 + $i * 3;
            $inhalt = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Bild Do Q', $bb, $bh, ($sb - $bb) / 2, ($sh - $bh) / 2);

            $objekte[$nr] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Contents %d 0 R '
                . '/Resources << /XObject << /Bild %d 0 R >> >> >>', $sb, $sh, $nr + 1, $nr + 2);
            $objekte[$nr + 1] = '<< /Length ' . strlen($inhalt) . " >>\nstream\n$inhalt\nendstream";
            $objekte[$nr + 2] = "<< /Type /XObject /Subtype /Image /Width $b /Height $h /ColorSpace $farbe /BitsPerComponent 8 "
                . '/Filter /DCTDecode /Length ' . strlen($jpeg) . " >>\nstream\n$jpeg\nendstream";
            $seiten[] = "$nr 0 R";
        }

        $objekte[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objekte[2] = '<< /Type /Pages /Kids [' . implode(' ', $seiten) . '] /Count ' . count($seiten) . ' >>';
        ksort($objekte);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $stellen = [];

        foreach ($objekte as $nr => $obj) {
            $stellen[$nr] = strlen($pdf);
            $pdf .= "$nr 0 obj\n$obj\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objekte) + 1) . "\n0000000000 65535 f \n";

        foreach ($stellen as $stelle) {
            $pdf .= sprintf("%010d 00000 n \n", $stelle);
        }

        return $pdf . 'trailer' . "\n<< /Size " . (count($objekte) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
