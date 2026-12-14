<?php
// Router für den PHP-Server der EspoCRM-Testinstanz (tools/wiederherstellung.sh --test) – dieselben Regeln wie der
// nginx-Block der echten Instanz, ohne nginx anzufassen. Dokumentwurzel ist der EspoCRM-Ordner; ausgeliefert wird nur
// /client und public/, nie data/ (Konfiguration). Fällt weg, sobald EspoCRM im Container läuft (Plan M3).
// SPDX-License-Identifier: AGPL-3.0-or-later

$wurzel = $_SERVER['DOCUMENT_ROOT'];
$pfad = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (str_contains($pfad, '..')) {
    http_response_code(400);
    return true;
}
if (str_starts_with($pfad, '/client/') && is_file($wurzel . $pfad)) {
    return false;   // statische Datei, liefert der eingebaute Server mit passendem Typ aus
}

$skript = match (true) {
    str_starts_with($pfad, '/api/v1/') => '/api/v1/index.php',
    str_starts_with($pfad, '/portal/') => '/portal/index.php',
    str_ends_with($pfad, '.php') && is_file("$wurzel/public$pfad") => $pfad,
    default => '/index.php',
};
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $skript;
$_SERVER['SCRIPT_FILENAME'] = "$wurzel/public$skript";
chdir(dirname($_SERVER['SCRIPT_FILENAME']));
require $_SERVER['SCRIPT_FILENAME'];
