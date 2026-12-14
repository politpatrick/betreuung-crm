<?php
/*
 * Tests: Dokumenttyp zwischen CRM und paperless (Wunsch des Nutzers: „soll sich gegenseitig pflegen und korrigieren“).
 * paperless führt: der nächtliche Abgleich übernimmt dessen Typ ins CRM, Umbenennungen inklusive; Dokumente, die es in
 * paperless nicht (mehr) gibt, bleiben unberührt. Dazu das Gerüst: Feld, Hook, Webhook-Route, geplanter Job, Ablage mit
 * Typ. Ohne Datenbank. Aufruf: php tests/dokumenttyp-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Paperless\DokumenttypAbgleich;

$t = EspoTest::start();
$md = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->get('metadata');

$crm = [
    'a' => [11, 'Bescheid'],     // stimmt
    'b' => [12, 'Rechnung'],     // in paperless geändert → Antrag
    'c' => [13, null],           // im CRM leer, paperless hat einen Typ
    'd' => [14, 'Rechnug'],      // Typ in paperless umbenannt (Rechnug → Rechnung)
    'e' => [15, 'Bescheid'],     // in paperless entfernt → leer
    'f' => [99, 'Bescheid'],     // gibt es in paperless nicht (mehr) → nicht anfassen
];
$paperless = [11 => 1, 12 => 3, 13 => 1, 14 => 2, 15 => null];
$typen = [1 => 'Bescheid', 2 => 'Rechnung', 3 => 'Antrag'];
check('Abgleich: paperless führt, nur Abweichungen', DokumenttypAbgleich::abweichungen($crm, $paperless, $typen),
    ['b' => 'Antrag', 'c' => 'Bescheid', 'd' => 'Rechnung', 'e' => null]);
check('Abgleich: Groß-/Kleinschreibung und Leerraum zählen nicht als Abweichung',
    DokumenttypAbgleich::abweichungen(['x' => [1, ' bescheid ']], [1 => 1], [1 => 'Bescheid']), []);

check('Feld am Dokument: Suchfeld mit den Typen aus paperless', [
    $md->get(['entityDefs', 'Document', 'fields', 'dokumenttyp', 'type']),
    $md->get(['entityDefs', 'Document', 'fields', 'dokumenttyp', 'view']),
], ['varchar', 'betreuung:views/fields/dokumenttyp']);
$layout = fn (string $art) => json_decode((string) file_get_contents(__DIR__
    . "/../src/files/custom/Espo/Modules/Betreuung/Resources/layouts/Document/$art.json"), true);
check('Dokumenttyp in Liste und Detail', [
    in_array('dokumenttyp', array_column($layout('list'), 'name'), true),
    str_contains(json_encode($layout('detail')), '"dokumenttyp"'),
], [true, true]);
check('Gerüst: Hook, Webhook-Route, geplanter Job', [
    class_exists('Espo\\Modules\\Betreuung\\Hooks\\Document\\DokumenttypNachPaperless'),
    in_array('/Betreuung/paperless/dokumentGeaendert', array_column(json_decode((string) file_get_contents(__DIR__
        . '/../src/files/custom/Espo/Modules/Betreuung/Resources/routes.json'), true), 'route'), true),
    $md->get(['app', 'scheduledJobs', 'BetreuungDokumenttypAbgleich', 'jobClassName']),
], [true, true, 'Espo\\Modules\\Betreuung\\Jobs\\DokumenttypAbgleich']);
check('Ablage nach paperless nimmt den Typ mit', str_contains((string) file_get_contents(__DIR__
    . '/../src/files/custom/Espo/Modules/Betreuung/Tools/Paperless/DokumentArchiv.php'), "'document_type'"), true);

$t->ende();
fertig();
