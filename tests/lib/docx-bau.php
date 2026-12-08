<?php
/*
 * Hilfen für Tests: kleine Word-Dateien bauen und lesen.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

const W_NS = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

/** @param array<string, string> $teile Pfad => Inhalt */
function docx_bauen(array $teile): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'dx');
    $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);

    foreach ($teile as $pfad => $inhalt) {
        $z->addFromString($pfad, $inhalt);
    }

    $z->close();
    $inhalt = (string) file_get_contents($tmp);
    unlink($tmp);

    return $inhalt;
}

/** @return array<string, string> Pfad => Inhalt */
function docx_lesen(string $docx): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'dx');
    file_put_contents($tmp, $docx);
    $z = new ZipArchive();
    $z->open($tmp);
    $teile = [];

    for ($i = 0; $i < $z->numFiles; $i++) {
        $teile[(string) $z->getNameIndex($i)] = (string) $z->getFromIndex($i);
    }

    $z->close();
    unlink($tmp);

    return $teile;
}

/** Einfache Word-Datei mit Text und optional eigener Kopfzeile. */
function docx_einfach(string $text, ?string $kopf = null, bool $mitR = true): string
{
    $ns = $mitR ? W_NS : 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
    $sect = $kopf !== null ? '<w:sectPr><w:headerReference w:type="default" r:id="rId9"/><w:pgSz w:w="11906" w:h="16838"/></w:sectPr>'
        : '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:docGrid w:linePitch="360"/></w:sectPr>';
    $teile = [
        '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . ($kopf !== null ? '<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>' : '')
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
        'word/_rels/document.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . ($kopf !== null ? '<Relationship Id="rId9" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/>' : '')
            . '</Relationships>',
        'word/document.xml' => '<?xml version="1.0"?><w:document ' . $ns . '><w:body><w:p><w:r><w:t xml:space="preserve">' . $text
            . '</w:t></w:r></w:p>' . $sect . '</w:body></w:document>',
    ];

    if ($kopf !== null) {
        $teile['word/header1.xml'] = '<?xml version="1.0"?><w:hdr ' . W_NS . '><w:p><w:r><w:t xml:space="preserve">' . $kopf . '</w:t></w:r></w:p></w:hdr>';
    }

    return docx_bauen($teile);
}

/** 1×1-PNG */
function png_klein(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
}
