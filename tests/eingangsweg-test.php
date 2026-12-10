<?php
/*
 * Tests (Plan 30): Eingangsweg einer abgerufenen Mail – Fax oder eBO nach den Absenderregeln der Einstellungen (genaue
 * Adresse oder @domain, Groß-/Kleinschreibung egal), sonst E-Mail; Dokumenttyp in paperless, für Anhänge nur bei Fax
 * und eBO. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/eingangsweg-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Utils\Config;
use Espo\Modules\Betreuung\Tools\Email\Eingangsweg;

$t = EspoTest::start();
$em = $t->em();

check('Regeln: genaue Adresse, @domain, sonst E-Mail', [
    Eingangsweg::art('Fax@Anbieter.de', ['fax@anbieter.de'], []),
    Eingangsweg::art('nachricht@ebo.example.org', ['fax@anbieter.de'], ['@ebo.example.org']),
    Eingangsweg::art('nachricht@sub.ebo.example.org', [], ['@ebo.example.org']),
    Eingangsweg::art('fax@anbieter.de.boese.de', ['@anbieter.de'], []),
    Eingangsweg::art('amt@stadt.de', ['fax@anbieter.de'], ['@ebo.example.org']),
    Eingangsweg::art('', [], []),
], ['Fax', 'eBO', 'eBO', 'E-Mail', 'E-Mail', 'E-Mail']);
check('Typ der Anhänge nur bei Fax und eBO', [Eingangsweg::anhangTyp('Fax'), Eingangsweg::anhangTyp('eBO'), Eingangsweg::anhangTyp('E-Mail')],
    ['Fax', 'eBO', null]);

$config = $t->create(Config::class);
$config->set('betreuungFaxAbsender', ['fax@anbieter.de']);
$config->set('betreuungEboAbsender', ['@ebo.example.org']);
$mail = $em->createEntity('Email', ['name' => 'Fax von 0301234', 'from' => 'fax@anbieter.de', 'status' => 'Archived']);
$weg = new Eingangsweg($config);  // mit den hier gesetzten Regeln
check('Einstellungen: Fax-Mail erkannt', $weg->fuer($em->getEntityById('Email', $mail->getId())), 'Fax');
$gesendet = $em->createEntity('Email', ['name' => 'Antwort', 'from' => 'fax@anbieter.de', 'status' => 'Sent']);
check('gesendete Mail ist immer E-Mail', $weg->fuer($em->getEntityById('Email', $gesendet->getId())), 'E-Mail');

$t->ende();
fertig();
