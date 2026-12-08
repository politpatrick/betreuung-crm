<?php
/*
 * Tests: Ablauffristen aus „bis“-Feldern der Themenkarten (Rundfunkbefreiung, Ausweis, Schwerbehindertenausweis,
 * Gesamtplan, Zuzahlungsbefreiung, Bewährung) – je Feld eine offene Aufgabe an der Stammblatt-Zeile, verschoben bei
 * neuem Datum, abgebrochen ohne Datum. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/ablauffristen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

$t = EspoTest::start();
$em = $t->em();
$offen = fn ($p, $feld) => iterator_to_array($em->getRDBRepository('Task')
    ->where(['betreuterId' => $p->getId(), 'fristFeld' => $feld, 'status!=' => ['Completed', 'Canceled']])->find());

$jahr = (int) date('Y') + 1;
$p = $t->person(['lastName' => 'Ablauf', 'rundfunkbefreitBis' => "$jahr-03-31"]);
$a = $offen($p, 'rundfunkbefreitBis');
check('Aufgabe zur Rundfunkbefreiung', count($a), 1);
$a = array_values($a)[0];
check('acht Wochen vorher (31.03. → 03.02.)', $a->get('dateEndDate'), "$jahr-02-03");
check('an der Stammblatt-Zeile', [$a->get('stammblattBereich'), $a->get('stammblattMerkmal')], ['wohnen', 'Energieversorger, Rundfunkbeitrag']);
check('Name und Art', [$a->get('name'), $a->get('fristart')], ['Rundfunkbeitragsbefreiung verlängern (bis 31.03.' . $jahr . ')', 'Ablauf/Verlängerung']);

$p->set('rundfunkbefreitBis', "$jahr-06-30");
$em->saveEntity($p);
$b = array_values($offen($p, 'rundfunkbefreitBis'));
check('neues Datum verschiebt dieselbe Aufgabe', [count($b), $b[0]->getId(), $b[0]->get('dateEndDate')], [1, $a->getId(), "$jahr-05-05"]);

$p->set(['rundfunkbefreitBis' => null, 'ausweisBis' => "$jahr-10-01"]);
$em->saveEntity($p);
check('ohne Datum abgebrochen', $em->getEntityById('Task', $a->getId())->get('status'), 'Canceled');
check('Ausweis: zwölf Wochen vorher', array_values($offen($p, 'ausweisBis'))[0]->get('dateEndDate') ?? null, date('Y-m-d', strtotime("$jahr-10-01 -12 weeks")));

// im Themen-Vorgang, wenn es ihn gibt
$q = $t->person(['lastName' => 'Ablauf2']);
$sv = $em->getRDBRepository('BetreuungStandardvorgang')->where(['kennung' => 'krankenversicherung'])->findOne();
$vg = $em->createEntity('Case', ['name' => 'Krankenkasse (Test)', 'status' => 'Offen', 'betreuterId' => $q->getId(), 'standardvorgangId' => $sv->getId()]);
$q->set('gesamtplanBis', "$jahr-12-31");
$em->saveEntity($q);
$g = array_values($offen($q, 'gesamtplanBis'))[0] ?? null;
check('Gesamtplan: Aufgabe an der Person ohne passenden Vorgang', [$g?->get('parentType'), $g?->get('stammblattBereich')], ['Betreuter', 'gesundheit']);
$q->set('zuzahlungsbefreitBis', "$jahr-12-31");
$em->saveEntity($q);
$z = array_values($offen($q, 'zuzahlungsbefreitBis'))[0] ?? null;
check('Zuzahlungsbefreiung im Themen-Vorgang', [$z?->get('parentType'), $z?->get('parentId')], ['Case', $vg->getId()]);

// beendete Betreuung: keine neuen
$r = $t->person(['lastName' => 'Ablauf3', 'status' => 'Verstorben']);
$r->set('ausweisBis', "$jahr-01-01");
$em->saveEntity($r);
check('beendete Betreuung ohne neue Fristen', count($offen($r, 'ausweisBis')), 0);

$t->ende();
fertig();
