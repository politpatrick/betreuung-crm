<?php
/*
 * Tests (ADR 0022): Rückkehr der Mac-App nach der Anmeldung über Pocket ID. Die App schickt die Anmeldung mit
 * gekennzeichnetem state ins Systemfenster (Passkeys gehen in WKWebView nicht); der Rücksprung landet wie immer auf
 * oauth-callback.php und wird nur mit diesem Kennzeichen an betreuung:// weitergereicht. Alles andere bleibt wie im Kern.
 * Aufruf: php tests/app-anmeldung-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\EntryPoints\OauthCallback;
use Espo\Modules\Betreuung\Tools\Anmeldung\AppRueckkehr;

$t = EspoTest::start();

check('Code mit App-Kennzeichen → an die App, state ohne Kennzeichen',
    AppRueckkehr::ziel(['code' => 'abc', 'state' => 'betreuung-app.k3x9']),
    'betreuung://anmeldung?code=abc&state=k3x9');
check('Fehler mit App-Kennzeichen → an die App, mit Beschreibung',
    AppRueckkehr::ziel(['error' => 'access_denied', 'error_description' => 'abgebrochen', 'state' => 'betreuung-app.k3x9']),
    'betreuung://anmeldung?error=access_denied&error_description=abgebrochen&state=k3x9');
check('Browser-Anmeldung (ohne Kennzeichen) → wie bisher', AppRueckkehr::ziel(['code' => 'abc', 'state' => 'k3x9']), null);
check('Kennzeichen ohne Code oder Fehler → nichts', AppRueckkehr::ziel(['state' => 'betreuung-app.k3x9']), null);
check('leerer state nach dem Kennzeichen → nichts', AppRueckkehr::ziel(['code' => 'abc', 'state' => 'betreuung-app.']), null);
check('fremde Parameter werden nicht weitergereicht',
    AppRueckkehr::ziel(['code' => 'a b', 'state' => 'betreuung-app.s', 'iss' => 'x', 'ziel' => 'https://evil.example']),
    'betreuung://anmeldung?code=a%20b&state=s');

// Der Kern trägt oauthCallback mit fester Klasse in app/entryPoints ein; diese Angabe hat Vorrang vor dem ClassFinder
$klasse = $t->create(Metadata::class)->get(['app', 'entryPoints', 'oauthCallback', 'className']);
check('EspoCRM nimmt für oauthCallback die Klasse der Erweiterung', $klasse, OauthCallback::class);

$t->ende();
fertig();
