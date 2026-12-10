<?php
/*
 * Tests (Plan 19): Aufgaben-Zuordnung (Berichtsaufgaben an den Vorgang „Rechtliche Betreuung“, Aufgabe kennt ihre
 * Person, auch über den Vorgang), Abgleich Betreuungsgericht Person ↔ Vorgang, Anschrift für Briefe (Einheit unter
 * Organisation, Postanschrift vor Hausanschrift, „z. Hd.“), Vergütungsentwürfe neu berechnen (ein fehlerhafter
 * Entwurf hält die übrigen nicht auf). Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/zuordnungen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\ORM\Repository\Option\SaveOption;
use Espo\Modules\Betreuung\Tools\Adressbuch\Anschrift;
use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;

$t = EspoTest::start();
$em = $t->em();
$neu = fn (string $typ, $e) => $em->getEntityById($typ, $e->getId());
$rb = function ($p, array $w = []) use ($em) {
    $v = $em->getRDBRepository('Case')->where(['betreuterId' => $p->getId(), 'vorgangsart' => AbrechnungService::VORGANGSART])->findOne();

    if ($v) {
        $v->set($w);
        $em->saveEntity($v);

        return $v;
    }

    return $em->createEntity('Case', $w + ['name' => 'Rechtliche Betreuung', 'vorgangsart' => AbrechnungService::VORGANGSART,
        'status' => 'Offen', 'betreuterId' => $p->getId()]);
};

// Gerichte und Anschriften
$org = $em->createEntity('Account', ['name' => 'Amtsgericht Prüfstadt', 'billingAddressStreet' => 'Postfach 12', 'billingAddressPostalCode' => '11111',
    'billingAddressCity' => 'Prüfstadt', 'shippingAddressStreet' => 'Gerichtsweg 1', 'shippingAddressPostalCode' => '11112',
    'shippingAddressCity' => 'Prüfstadt']);
$einheit = $em->createEntity('Account', ['name' => 'Betreuungsgericht', 'uebergeordnetId' => $org->getId()]);
$org2 = $em->createEntity('Account', ['name' => 'Amtsgericht Zweitstadt', 'shippingAddressStreet' => 'Hausweg 3', 'shippingAddressPostalCode' => '22222',
    'shippingAddressCity' => 'Zweitstadt']);
$sachbearbeiterin = $em->createEntity('Contact', ['firstName' => 'Sabine', 'lastName' => 'Sach', 'accountId' => $einheit->getId()]);

// Anschrift
$a = $t->create(Anschrift::class);
check('Einheit unter ihrer Organisation, Postanschrift der Organisation', $a->block($neu('Account', $einheit)),
    "Amtsgericht Prüfstadt\nBetreuungsgericht\nPostfach 12\n11111 Prüfstadt");
check('Ansprechpartnerin ohne eigene Anschrift: „z. Hd.“ unter der Einheit', $a->block($neu('Contact', $sachbearbeiterin)),
    "Amtsgericht Prüfstadt\nBetreuungsgericht\nz. Hd. Sabine Sach\nPostfach 12\n11111 Prüfstadt");
check('nur Hausanschrift: die wird genommen', $a->block($neu('Account', $org2)), "Amtsgericht Zweitstadt\nHausweg 3\n22222 Zweitstadt");

// Betreuungsgericht Person ↔ Vorgang
$p = $t->person(['firstName' => 'Zora', 'lastName' => 'Zuordnung', 'aktenzeichen' => 'XVII 7/26', 'betreuungsgerichtId' => $einheit->getId(),
    'addressStreet' => 'Ringstr. 5', 'addressPostalCode' => '11111', 'addressCity' => 'Prüfstadt']);
$v = $rb($p);
check('Vorgang „Rechtliche Betreuung“: Organisation des Gerichts der Person', $neu('Case', $v)->get('accountId'), $org->getId());
$v = $neu('Case', $v);
$v->set('accountId', $org2->getId());
$em->saveEntity($v);
check('Gericht am Vorgang geändert: Person übernimmt es', $neu('Betreuter', $p)->get('betreuungsgerichtId'), $org2->getId());
$v = $neu('Case', $v);
$v->set('accountId', $org->getId());
$em->saveEntity($v);
$pp = $neu('Betreuter', $p);
$pp->set('betreuungsgerichtId', $einheit->getId());
$em->saveEntity($pp);
$v = $neu('Case', $v);
$v->set('description', 'nochmals gespeichert');
$em->saveEntity($v);
check('Person hat eine Einheit dieser Organisation: bleibt die Einheit', $neu('Betreuter', $p)->get('betreuungsgerichtId'), $einheit->getId());

// Aufgaben: Berichtsaufgaben an den Vorgang, Person an jeder Aufgabe
$bericht = $em->createEntity('Task', ['name' => 'Jahresbericht (Test)', 'status' => 'Not Started', 'fristart' => 'Jahresbericht',
    'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
check('Berichtsaufgabe an der Person: hängt am Vorgang „Rechtliche Betreuung“, Person bleibt',
    [$neu('Task', $bericht)->get('parentType'), $neu('Task', $bericht)->get('parentId'), $neu('Task', $bericht)->get('betreuterId')],
    ['Case', $v->getId(), $p->getId()]);
$antrag = $em->createEntity('Task', ['name' => 'Antrag (Test)', 'status' => 'Not Started', 'fristart' => 'Antrag',
    'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
check('andere Aufgabe bleibt an der Person', [$neu('Task', $antrag)->get('parentType'), $neu('Task', $antrag)->get('betreuterId')], ['Betreuter', $p->getId()]);

$q = $t->person(['firstName' => 'Quirin', 'lastName' => 'Zuordnung']);
$offen = $em->createEntity('Task', ['name' => 'Vermögensverzeichnis (Test)', 'status' => 'Not Started', 'fristart' => 'Vermögensverzeichnis',
    'parentType' => 'Betreuter', 'parentId' => $q->getId()]);
$erledigt = $em->createEntity('Task', ['name' => 'Anfangsbericht (Test)', 'status' => 'Completed', 'fristart' => 'Anfangsbericht',
    'parentType' => 'Betreuter', 'parentId' => $q->getId()]);
$em->getRDBRepository('Case')->where(['betreuterId' => $q->getId(), 'vorgangsart' => AbrechnungService::VORGANGSART])->findOne()
    && check('Vorbedingung: Quirin noch ohne Vorgang „Rechtliche Betreuung“', 'vorhanden', 'keiner');
$vq = $rb($q);
check('Vorgang später angelegt: offene Berichtsaufgaben ziehen um, erledigte bleiben',
    [$neu('Task', $offen)->get('parentId'), $neu('Task', $erledigt)->get('parentType')], [$vq->getId(), 'Betreuter']);

$wohnen = $em->createEntity('Case', ['name' => 'Wohnen (Test)', 'status' => 'Offen', 'betreuterId' => $q->getId()]);
$amVorgang = $em->createEntity('Task', ['name' => 'Rückfrage (Test)', 'status' => 'Not Started', 'parentType' => 'Case', 'parentId' => $wohnen->getId()]);
check('Aufgabe am Vorgang kennt die Person', $neu('Task', $amVorgang)->get('betreuterId'), $q->getId());
$wohnen = $neu('Case', $wohnen);
$wohnen->set('betreuterId', $p->getId());
$em->saveEntity($wohnen);
check('Vorgang wechselt die Person: seine Aufgaben auch', $neu('Task', $amVorgang)->get('betreuterId'), $p->getId());

// Vergütungsentwürfe
$vorlage = $em->getRDBRepository(AbrechnungService::VORLAGE)->where(['art*' => '%Stufe%'])->findOne()
    ?? $em->getRDBRepository(AbrechnungService::VORLAGE)->findOne();
$r = $em->createEntity('Betreuter', ['firstName' => 'Renate', 'lastName' => 'Rechnung', 'status' => 'Aktiv', 'aktenzeichen' => 'XVII 8/26',
    'bestellungsdatum' => '2025-01-01', 'verguetung' => 'Mittellos (Staatskasse)', 'betreuungsgerichtId' => $einheit->getId(),
    'addressStreet' => 'Weg 2', 'addressPostalCode' => '11111', 'addressCity' => 'Prüfstadt']);
$vr = $rb($r, ['betreuungBeginn' => '2025-01-01', 'abrechnungsvorlageId' => $vorlage->getId()]);
$service = $t->create(AbrechnungService::class);
$entwurf = $service->naechsteAbrechnung($vr->getId());
check('Entwurf mit Aktenzeichen und Gerichtsanschrift', [$neu('BetreuungAbrechnung', $entwurf)->get('aktenzeichen'),
    str_starts_with((string) $neu('BetreuungAbrechnung', $entwurf)->get('gerichtAnschrift'), "Amtsgericht Prüfstadt\nBetreuungsgericht")],
    ['XVII 8/26', true]);
$rr = $neu('Betreuter', $r);
$rr->set('aktenzeichen', 'XVII 8/26 neu');
$em->saveEntity($rr);
check('Aktenzeichen der Person geändert: Entwurf zieht nach', $neu('BetreuungAbrechnung', $entwurf)->get('aktenzeichen'), 'XVII 8/26 neu');

// ein kaputter Entwurf (Vorgang gelöscht) darf die übrigen nicht aufhalten
$kaputt = $em->createEntity('Betreuter', ['firstName' => 'Kai', 'lastName' => 'Kaputt', 'status' => 'Aktiv']);
$vk = $rb($kaputt, ['betreuungBeginn' => '2025-01-01', 'abrechnungsvorlageId' => $vorlage->getId()]);
$em->createEntity('BetreuungAbrechnung', ['name' => 'Entwurf ohne Vorgang', 'status' => 'Entwurf', 'betreuterId' => $kaputt->getId(),
    'vorgangId' => $vk->getId(), 'art' => 'Berufsbetreuer'], [SaveOption::SKIP_HOOKS => true]);
$em->getPDO()->prepare('UPDATE `case` SET deleted = 1 WHERE id = ?')->execute([$vk->getId()]);
$em->getPDO()->prepare('UPDATE betreuter SET aktenzeichen = ? WHERE id = ?')->execute(['XVII 8/26 zuletzt', $r->getId()]);
try {
    $service->aktualisiereEntwuerfe([]);
    $fehler = null;
} catch (Throwable $e) {
    $fehler = get_class($e);
}
check('fehlerhafter Entwurf: kein Abbruch, die übrigen werden neu berechnet',
    [$fehler, $neu('BetreuungAbrechnung', $entwurf)->get('aktenzeichen')], [null, 'XVII 8/26 zuletzt']);

$t->ende();
fertig();
