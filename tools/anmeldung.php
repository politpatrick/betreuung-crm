<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Anmeldung über Pocket ID in EspoCRM ein- oder ausschalten (Plan 31, ADR 0020). Aufgerufen von
 * tools/anmeldung-einrichten.sh; das Client-Geheimnis kommt über die Umgebung (ESPO_OIDC_SECRET), nicht als Argument.
 *   php tools/anmeldung.php einschalten <Client-ID> [POCKET_ID_URL] [ESPO_DIR]
 *   php tools/anmeldung.php zurueck [ESPO_DIR]
 */

$aktion = $argv[1] ?? '';
$espoDir = rtrim(($aktion === 'zurueck' ? ($argv[2] ?? null) : ($argv[4] ?? null)) ?? getenv('HOME') . '/Sites/espocrm', '/');

if (!in_array($aktion, ['einschalten', 'zurueck'], true) || !is_file("$espoDir/bootstrap.php")
    || ($aktion === 'einschalten' && (empty($argv[2]) || !getenv('ESPO_OIDC_SECRET')))) {
    fwrite(STDERR, "Aufruf: ESPO_OIDC_SECRET=… php tools/anmeldung.php einschalten <Client-ID> [POCKET_ID_URL] [ESPO_DIR]\n"
        . "        php tools/anmeldung.php zurueck [ESPO_DIR]\n");
    exit(1);
}

chdir($espoDir);
require 'bootstrap.php';

use Espo\Core\Utils\Config\ConfigWriter;
use Espo\Modules\Betreuung\Tools\Anmeldung\Oidc;

$app = new Espo\Core\Application();
$app->setupSystemUser();
$container = $app->getContainer();

if ($aktion === 'zurueck') {
    $werte = Oidc::zurueck();
} else {
    $url = rtrim($argv[3] ?? 'http://localhost:1411', '/');
    $json = @file_get_contents("$url/.well-known/openid-configuration", false, stream_context_create(['http' => ['timeout' => 10]]));
    $discovery = json_decode((string) $json, true);

    if (!is_array($discovery)) {
        fwrite(STDERR, "Pocket ID antwortet unter $url nicht.\n");
        exit(1);
    }

    $werte = Oidc::einstellungen($discovery, $argv[2], (string) getenv('ESPO_OIDC_SECRET'));
}

$writer = $container->getByClass(Espo\Core\InjectableFactory::class)->create(ConfigWriter::class);
$writer->setMultiple($werte);
$writer->save();
$container->getByClass(Espo\Core\DataManager::class)->clearCache();

echo $aktion === 'zurueck' ? "EspoCRM: Anmeldung wieder mit Benutzername und Passwort.\n"
    : "EspoCRM: Anmeldung über Pocket ID eingeschaltet (Admins weiter auch mit Passwort).\n";
