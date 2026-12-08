<?php
/*
 * Tests: PDF-Formulare (Plan 2c.8) – Felder mit qpdf lesen, Feldzuordnung (PDF-Feld = Wert mit Platzhaltern, Bedingungen),
 * Füllen von Text, Kästchen und Auswahl, Formular im Briefdialog und als Dokument der Person.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/formular-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';
require __DIR__ . '/lib/pdf-formular.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Formulare\PdfFormular;

$t = EspoTest::start();
$em = $t->em();
$pf = $t->create(PdfFormular::class);

check('qpdf gefunden', $pf->qpdf() !== null, true);
$felder = $pf->felder(pdf_formular());
check('Felder gelesen', array_map(fn ($f) => [$f['name'], $f['typ']], $felder),
    [['Vorname', 'text'], ['Anschrift', 'text'], ['Eilig', 'kaestchen'], ['Antragsart', 'auswahl']]);
check('Beschreibung und Optionen', [$felder[0]['beschreibung'], $felder[3]['optionen']], ['Vorname der antragstellenden Person', ['Erstantrag', 'Weiterbewilligung']]);

$gefuellt = $pf->fuellen(pdf_formular(), ['Vorname' => 'Jürgen', 'Anschrift' => "Lindenallee 12\n12347 Musterstadt", 'Eilig' => 'ja', 'Antragsart' => 'Weiterbewilligung']);
$werte = array_column($pf->felder($gefuellt), 'wert', 'name');
check('Werte im PDF', $werte, ['Vorname' => 'Jürgen', 'Anschrift' => "Lindenallee 12\n12347 Musterstadt", 'Eilig' => 'Ja', 'Antragsart' => 'Weiterbewilligung']);
$leer = array_column($pf->felder($pf->fuellen(pdf_formular(), ['Eilig' => 'nein'])), 'wert', 'name');
check('Kästchen „nein“ bleibt aus', $leer['Eilig'], 'Off');

// Formular als Vorlage: Zuordnung wird beim Hochladen vorbereitet
$att = $em->createEntity('Attachment', ['name' => 'Antrag.pdf', 'type' => 'application/pdf', 'role' => 'Attachment', 'contents' => pdf_formular()]);
$f = $em->createEntity('BetreuungFormular', ['name' => 'Test-Antrag', 'dateiId' => $att->getId(), 'aktiv' => true]);
check('Zuordnung vorbereitet', array_values(array_filter(explode("\n", (string) $f->get('zuordnung')), fn ($z) => !str_starts_with($z, '#') && trim($z) !== '')),
    ['Vorname = ', 'Anschrift = ', 'Eilig = ', 'Antragsart = ']);
$f->set('zuordnung', "# Antragsteller\nVorname = {{betreuter.vorname}}\nAnschrift = {{betreuter.anschrift}}\n"
    . "Eilig = {{#wenn betreuter.einwilligungsvorbehalt}}ja{{/wenn}}\nAntragsart = Erstantrag\nGibtsNicht = egal");
$em->saveEntity($f);

$p = $t->person(['firstName' => 'Erna', 'lastName' => 'Formular', 'addressStreet' => 'Am Markt 2', 'addressPostalCode' => '12345', 'addressCity' => 'Teststadt',
    'einwilligungsvorbehalt' => true]);
$b = $t->create(BriefService::class);
$v = array_values(array_filter($b->briefOptionen($p->getId())->vorlagen, fn ($x) => $x['id'] === 'Formular:' . $f->getId()))[0] ?? null;
check('Formular im Briefdialog', $v['name'] ?? null, 'Formular: Test-Antrag');
$doc = $b->briefErstellen((object) ['betreuterId' => $p->getId(), 'vorlageId' => 'Formular:' . $f->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
$datei = $em->getEntityById('Attachment', $doc->get('fileId'));
check('Dokument ist ein PDF', [$datei->get('type'), str_ends_with((string) $datei->get('name'), '.pdf'), $doc->get('formularId')], ['application/pdf', true, $f->getId()]);
$werte = array_column($pf->felder($em->getRDBRepository('Attachment')->getContents($datei)), 'wert', 'name');
check('Formular aus der Akte gefüllt', [$werte['Vorname'], str_contains($werte['Anschrift'], 'Teststadt'), $werte['Eilig'], $werte['Antragsart']],
    ['Erna', true, 'Ja', 'Erstantrag']);

$t->ende();
fertig();
