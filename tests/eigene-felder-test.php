<?php
/*
 * Tests: Eigene Stammdatenfelder (Wunsch des Nutzers, 15.12.2026) – Feld an der Person anlegen, in der Themenkarte,
 * im Vorgang und als Platzhalter; Art fest; Löschen nur ohne Einträge; Standardvorgang aus dem Feld.
 * Ohne Transaktion (der Feld-Manager ändert die Tabelle, das beendet sie): alles wird am Ende ausdrücklich entfernt.
 * Aufruf: php tests/eigene-felder-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Application;
use Espo\Core\InjectableFactory;
use Espo\Modules\Betreuung\Tools\Felder\EigeneFelder;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\ORM\EntityManager;


$dir = getenv('ESPO_DIR') ?: getenv('HOME') . '/Sites/espocrm';
chdir($dir);
require_once $dir . '/bootstrap.php';
$app = new Application();
$app->setupSystemUser();

check('Name aus der Bezeichnung', [EigeneFelder::basisname('Haustier & Versorgung'), EigeneFelder::basisname('Größe in cm'),
    EigeneFelder::basisname('3G-Status')], ['haustierVersorgung', 'groesseInCm', 'feld3gStatus']);
check('Werte je Zeile, ohne Leere und Doppelte', EigeneFelder::werte("Hund\n\n Katze \nHund"), ['Hund', 'Katze']);
$c = $app->getContainer();
$em = $c->getByClass(EntityManager::class);
$neu = fn (string $k) => $c->getByClass(InjectableFactory::class)->create($k);
$md = fn () => $c->get('metadata');

$feld = $person = $sv = null;
$pdo = $em->getPDO();
// wie im übrigen Test: paperless aus (sonst legt die Person einen Tag an)
$paperless = $pdo->query("SELECT enabled FROM integration WHERE id = 'Paperless'")->fetchColumn();
$pdo->exec("UPDATE integration SET enabled = 0 WHERE id = 'Paperless'");

try {
    $feld = $em->createEntity('BetreuungFeld', ['name' => 'Testfeld Haustier', 'typ' => 'Auswahl', 'optionen' => "Hund\nKatze",
        'bereich' => 'wohnen', 'merkmal' => 'Haushaltsführung, Versorgung']);
    $name = (string) $feld->get('feld');
    $defs = $md()->get(['entityDefs', 'Betreuter', 'fields', $name]) ?? [];
    check('Feld an der Person angelegt (Auswahl mit leerem Wert, im Verlauf)', [str_starts_with($name, 'c'), $defs['type'] ?? null,
        $defs['options'] ?? null, $defs['audited'] ?? null], [true, 'enum', ['', 'Hund', 'Katze'], true]);

    $person = $em->createEntity('Betreuter', ['firstName' => 'Test', 'lastName' => 'EigeneFelder', 'status' => 'Aktiv', $name => 'Katze']);
    $st = $neu(Stammblatt::class);
    $karte = array_values(array_filter($st->zeilen($person->getId(), 'wohnen'), fn ($z) => $z['merkmal'] === 'Haushaltsführung, Versorgung'))[0];
    check('In der Themenkarte hinter den mitgelieferten Feldern', end($karte['felder']), $name);
    check('Im Stammblatt (Abschnitt „Eigene Felder“)', $st->platzhalter($person)['eigeneFelder'],
        [['bereich' => 'Wohnen', 'merkmal' => 'Haushaltsführung, Versorgung', 'label' => 'Testfeld Haustier', 'wert' => 'Katze']]);

    $feld->set('typ', 'Text');
    try {
        $em->saveEntity($feld);
        $art = 'gespeichert';
    } catch (Throwable $e) {
        $art = 'abgelehnt';
    }
    check('Art lässt sich nicht ändern', $art, 'abgelehnt');
    $feld = $em->getEntityById('BetreuungFeld', $feld->getId());

    $feld->set('optionen', "Hund\nKatze\nVogel");
    $em->saveEntity($feld);
    check('Neuer Wert in der Auswahl', $md()->get(['entityDefs', 'Betreuter', 'fields', $name, 'options']), ['', 'Hund', 'Katze', 'Vogel']);

    $sv = $neu(EigeneFelder::class)->standardvorgang($feld);
    check('Standardvorgang aus dem Feld', [$sv->get('name'), $sv->get('vorgangsart'), $sv->get('stammblattZeilen'), $sv->get('signale')],
        ['Testfeld Haustier', 'Wohnen', 'wohnen | Haushaltsführung, Versorgung', 'feld:' . $name]);

    try {
        $em->removeEntity($feld);
        $loeschen = 'gelöscht';
    } catch (Throwable $e) {
        $loeschen = get_class($e);
    }
    check('Löschen mit Eintrag verweigert', [$loeschen, (bool) $md()->get(['entityDefs', 'Betreuter', 'fields', $name])],
        ['Espo\Core\Exceptions\Conflict', true]);

    $feld = $em->getEntityById('BetreuungFeld', $feld->getId());
    $feld->set('aktiv', false);
    $em->saveEntity($feld);
    $st2 = $neu(Stammblatt::class);
    check('Ausgeblendet: nicht mehr in der Karte, Eintrag bleibt', [in_array($name, array_merge(...array_map(fn ($a) => $a['felder'] ?? [],
        array_values(array_column($st2->bereiche(), 'angaben', 'name')['wohnen']))), true),
        $em->getEntityById('Betreuter', $person->getId())->get($name)], [false, 'Katze']);
} finally {
    $sv && $em->getPDO()->exec("DELETE FROM betreuung_standardvorgang WHERE id = " . $em->getPDO()->quote($sv->getId()));
    if ($person) {
        $id = $pdo->quote($person->getId());
        $pdo->exec("DELETE FROM task WHERE betreuter_id = $id OR (parent_type = 'Betreuter' AND parent_id = $id)");
        $pdo->exec("DELETE FROM note WHERE parent_type = 'Betreuter' AND parent_id = $id");
        $pdo->exec("DELETE FROM betreuter WHERE id = $id");
        $pdo->exec('ALTER TABLE betreuter AUTO_INCREMENT = 1');
    }
    if ($feld) {
        $f = $em->getEntityById('BetreuungFeld', $feld->getId());
        $f && $em->removeEntity($f);
        $em->getPDO()->exec("DELETE FROM betreuung_feld WHERE id = " . $em->getPDO()->quote($feld->getId()));
        $name = (string) $feld->get('feld');
        check('Aufgeräumt: Feld an der Person entfernt', (bool) $md()->get(['entityDefs', 'Betreuter', 'fields', $name]), false);
        // EspoCRM lässt die leere Spalte stehen – für das Testfeld mit entfernen
        $spalte = strtolower((string) preg_replace('/[A-Z]/', '_$0', $name));
        $pdo->query("SHOW COLUMNS FROM betreuter LIKE " . $pdo->quote($spalte))->rowCount() && $pdo->exec("ALTER TABLE betreuter DROP COLUMN `$spalte`");
    }
    $paperless !== false && $pdo->prepare("UPDATE integration SET enabled = ? WHERE id = 'Paperless'")->execute([$paperless]);
}

fertig();
