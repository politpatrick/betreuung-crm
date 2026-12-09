<?php
/*
 * Tests: Änderungsprotokoll (Plan 14c) – welche Felder protokolliert werden (rechtlich/sensibel, nicht die freien Texte
 * der persönlichen Sicht), alte und neue Werte im Protokoll, Einträge im Verlauf der Person beim Anlegen und Löschen von
 * Angaben, Vermögen, Genehmigungen, Zahlungen, Stammblatt-Zeilen und Kontobewegungen sowie bei Rollen in der Akte; Recht
 * „Audit-Protokoll“ für die Rolle Betreuer/in. Gegen EspoCRM, alles wird zurückgerollt.
 * Aufruf: php tests/aenderungsprotokoll-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Buchungen;

$t = EspoTest::start();
$em = $t->em();
$meta = $t->create(Metadata::class);
$protokolliert = fn (string $typ, array $felder) => array_map(fn ($f) => (bool) $meta->get(['entityDefs', $typ, 'fields', $f, 'audited']), $felder);

check('Person: Identität, Anschrift, Verfahren, Vorsorge, Gesundheit protokolliert', $protokolliert('Betreuter',
    ['name', 'geburtsdatum', 'address', 'emailAddress', 'phoneNumber', 'richter', 'vorsorgevollmachtDatum', 'patientenverfuegungOrt',
        'behandlungswuensche', 'sucht', 'therapien', 'pflegeleistungen']), array_fill(0, 12, true));
check('Person: freie Texte der persönlichen Sicht nicht', $protokolliert('Betreuter', ['sichtGut', 'sichtBelastung', 'biografie', 'interessen', 'kinder']),
    array_fill(0, 5, false));
check('Angaben, Vermögen, Kontobewegungen, Genehmigungen, Zahlungen', [
    ...$protokolliert('BetreuungAngabe', ['name', 'code', 'dosierung', 'seit', 'bis']),
    ...$protokolliert('BetreuungVermoegen', ['institut', 'nummer', 'zugriff']),
    ...$protokolliert('BetreuungBuchung', ['datum', 'betrag', 'gegenseite']),
    ...$protokolliert('BetreuungGenehmigung', ['art', 'aktenzeichen']),
    ...$protokolliert('BetreuungZahlung', ['partner', 'turnus']),
], array_fill(0, 15, true));

$p = $t->person(['firstName' => 'Paula', 'lastName' => 'Protokoll', 'geburtsdatum' => '1950-01-01']);
$pid = $p->getId();
$verlauf = fn () => array_map(fn ($n) => $n->get('post'), iterator_to_array($em->getRDBRepository('Note')
    ->where(['parentType' => 'Betreuter', 'parentId' => $pid, 'type' => 'Post'])->order('number')->find()));
$letzter = fn () => (string) (array_slice($verlauf(), -1)[0] ?? '');

$p->set('geburtsdatum', '1950-02-01');
$em->saveEntity($p);
$audit = $em->getRDBRepository('Note')->where(['parentType' => 'Betreuter', 'parentId' => $pid, 'type' => 'Update'])->order('number', 'DESC')->findOne();
$daten = json_decode(json_encode($audit?->get('data')), true);
check('Feldänderung mit altem und neuem Wert', [$daten['attributes']['was']['geburtsdatum'] ?? null, $daten['attributes']['became']['geburtsdatum'] ?? null],
    ['1950-01-01', '1950-02-01']);

$diag = $em->createEntity('BetreuungAngabe', ['betreuterId' => $pid, 'art' => 'diagnose', 'name' => 'Demenz', 'code' => 'F03']);
check('Verlauf: Angabe angelegt', $letzter(), 'Diagnose angelegt: F03 Demenz');
$med = $em->createEntity('BetreuungAngabe', ['betreuterId' => $pid, 'art' => 'medikament', 'name' => 'Donepezil', 'dosierung' => '5 mg']);
$med->set('dosierung', '10 mg');
$em->saveEntity($med);
$audit = $em->getRDBRepository('Note')->where(['parentType' => 'BetreuungAngabe', 'parentId' => $med->getId(), 'type' => 'Update'])->findOne();
check('Änderung an einer Angabe im Protokoll der Angabe', json_decode(json_encode($audit?->get('data')), true)['attributes']['was']['dosierung'] ?? null, '5 mg');
$em->removeEntity($diag);
check('Verlauf: Angabe gelöscht', $letzter(), 'Diagnose gelöscht: F03 Demenz');

$sparkasse = $em->createEntity('Account', ['name' => 'Sparkasse Protokolltest']);
$konto = $em->createEntity('BetreuungVermoegen', ['betreuterId' => $pid, 'name' => 'Girokonto', 'art' => 'Girokonto', 'seite' => 'Vermögen',
    'institutId' => $sparkasse->getId()]);
check('Verlauf: Vermögensposten angelegt', $letzter(), 'Vermögensposten angelegt: Girokonto (Sparkasse Protokolltest)');
$em->createEntity('BetreuungVermoegensstand', ['postenId' => $konto->getId(), 'stichtag' => '2026-01-01', 'betrag' => 1234.5]);
check('Verlauf: Stand angelegt', $letzter(), 'Vermögensstand angelegt: Girokonto zum 01.01.2026: 1.234,50 €');
$em->createEntity('BetreuungGenehmigung', ['betreuterId' => $pid, 'art' => 'Unterbringung (§ 1831 Abs. 1 BGB)', 'name' => 'Unterbringung']);
check('Verlauf: Genehmigung angelegt', $letzter(), 'Genehmigung angelegt: Unterbringung (§ 1831 Abs. 1 BGB)');
$em->createEntity('BetreuungZahlung', ['betreuterId' => $pid, 'name' => 'Altersrente', 'richtung' => 'Einnahme', 'betrag' => 900, 'turnus' => 'monatlich',
    'beginn' => '2026-01-01']);
check('Verlauf: Zahlung angelegt', $letzter(), 'Zahlung angelegt: Altersrente (Einnahme, 900,00 € monatlich)');
$em->createEntity('BetreuungMerkmal', ['betreuterId' => $pid, 'bereich' => 'wohnen', 'merkmal' => 'Wohnform, Vermieter / Einrichtung', 'istStand' => 'Heim']);
check('Verlauf: Stammblatt-Zeile angelegt', $letzter(), 'Stammblatt-Zeile angelegt: Wohnform, Vermieter / Einrichtung');

$vorher = count($verlauf());
$em->createEntity('BetreuungBuchung', ['postenId' => $konto->getId(), 'datum' => '2026-01-05', 'betrag' => -20, 'gegenseite' => 'Apotheke', 'herkunft' => 'Import']);
check('Kontobewegung aus Import: kein Einzeleintrag', count($verlauf()), $vorher);
$em->createEntity('BetreuungBuchung', ['postenId' => $konto->getId(), 'datum' => '2026-01-06', 'betrag' => -5.5, 'gegenseite' => 'Bäcker', 'herkunft' => 'Hand']);
check('Kontobewegung von Hand: Eintrag', $letzter(), 'Kontobewegung angelegt: Girokonto 06.01.2026 −5,50 € Bäcker');
$csv = "Buchungstag;Betrag;Empfänger\n07.01.2026;-12,00;Friseur\n08.01.2026;-3,00;Kiosk\n";
$t->create(Buchungen::class)->import($konto->getId(), $csv, ['datum' => 'Buchungstag', 'betrag' => 'Betrag', 'gegenseite' => 'Empfänger']);
check('Kontoauszug: ein Eintrag je Import', [count($verlauf()), $letzter()], [$vorher + 2, 'Kontoauszug eingelesen: Girokonto, 2 neue Kontobewegungen']);

$vorher = count($verlauf());
$em->createEntity('BetreuungAngabe', ['betreuterId' => $pid, 'art' => 'allergie', 'name' => 'Penicillin'], ['silent' => true]);
check('automatisch (silent): kein Eintrag', count($verlauf()), $vorher);

// Rollen in der Akte
$kasse = $em->createEntity('Account', ['name' => 'Test-Kasse Protokoll']);
$bet = $t->create(Beteiligte::class);
$bet->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Krankenkasse', 'seit' => '2024-01-01']);
check('Verlauf: Beteiligte hinzugefügt', $letzter(), 'Beteiligte hinzugefügt: Test-Kasse Protokoll – Rolle Krankenkasse, seit 01.01.2024');
$vorher = count($verlauf());
$bet->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Krankenkasse', 'seit' => '2024-01-01']);
check('unveränderte Rolle: kein Eintrag', count($verlauf()), $vorher);
$bet->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Pflegekasse', 'bis' => '2026-12-31', 'notfallkontakt' => true]);
check('Verlauf: Beteiligte geändert (alt → neu)', $letzter(),
    'Beteiligte geändert: Test-Kasse Protokoll – Rolle Krankenkasse → Pflegekasse; Notfallkontakt nein → ja; bis – → 31.12.2026');
$bet->entfernen($p, 'Account', $kasse->getId());
check('Verlauf: Beteiligte entfernt', $letzter(), 'Beteiligte entfernt: Test-Kasse Protokoll – Rolle Pflegekasse');

$rolle = $em->getRDBRepository('Role')->where(['name' => 'Betreuer/in'])->findOne();
check('Rolle Betreuer/in darf das Audit-Protokoll sehen', $rolle?->get('auditPermission'), 'yes');

$t->ende();
fertig();
