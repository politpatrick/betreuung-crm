<?php
/*
 * Tests: mitgelieferte Word-Vorlagen – jede früher ausgelieferte Fassung (Git-Historie) steht in
 * src/scripts/vorlagen-fruehere.json, damit die Installation unveränderte Vorlagen durch die neue Fassung ersetzt.
 * Aufruf: php tests/vorlagen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

$wurzel = dirname(__DIR__);
$liste = json_decode((string) file_get_contents("$wurzel/src/scripts/vorlagen-fruehere.json"), true);
$fehlt = [];

foreach (glob("$wurzel/src/scripts/*.docx") as $datei) {
    $pfad = 'src/scripts/' . basename($datei);

    foreach (array_filter(explode("\n", (string) shell_exec('git -C ' . escapeshellarg($wurzel) . ' rev-list HEAD -- ' . escapeshellarg($pfad)))) as $c) {
        $inhalt = shell_exec('git -C ' . escapeshellarg($wurzel) . ' show ' . escapeshellarg("$c:$pfad") . ' 2>/dev/null');
        $inhalt && !in_array(md5($inhalt), $liste[basename($datei)] ?? [], true) && $fehlt[] = basename($datei) . '@' . substr($c, 0, 7);
    }
}

check('alle früheren Fassungen bekannt', $fehlt, []);
fertig();
