<?php
/*
 * Tests (Plan 31, ADR 0020): Einstellungen für die Anmeldung über Pocket ID – aus dem Discovery-Dokument entstehen die
 * EspoCRM-Werte (Endpunkte, Algorithmen, Benutzer über preferred_username, nicht neu anlegen, Admins mit Passwort als
 * Notausgang); „zurück“ stellt die Passwort-Anmeldung wieder her. Ohne Datenbank. Aufruf: php tests/anmeldung-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\BadRequest;
use Espo\Modules\Betreuung\Tools\Anmeldung\Oidc;

$t = EspoTest::start();

$discovery = [
    'issuer' => 'http://localhost:1411',
    'authorization_endpoint' => 'http://localhost:1411/authorize',
    'token_endpoint' => 'http://localhost:1411/api/oidc/token',
    'userinfo_endpoint' => 'http://localhost:1411/api/oidc/userinfo',
    'jwks_uri' => 'http://localhost:1411/.well-known/jwks.json',
    'end_session_endpoint' => 'http://localhost:1411/api/oidc/end-session',
    'id_token_signing_alg_values_supported' => ['RS256', 'ES256'],
];
$e = Oidc::einstellungen($discovery, 'client-123', 'geheim');

check('Endpunkte aus dem Discovery-Dokument', [$e['authenticationMethod'], $e['oidcAuthorizationEndpoint'], $e['oidcTokenEndpoint'],
    $e['oidcUserInfoEndpoint'], $e['oidcJwksEndpoint'], $e['oidcClientId'], $e['oidcClientSecret']],
    ['Oidc', 'http://localhost:1411/authorize', 'http://localhost:1411/api/oidc/token', 'http://localhost:1411/api/oidc/userinfo',
        'http://localhost:1411/.well-known/jwks.json', 'client-123', 'geheim']);
check('nur Algorithmen, die EspoCRM kennt', $e['oidcJwtSignatureAlgorithmList'], ['RS256']);
check('Benutzer zuordnen statt anlegen; Admins mit Passwort, normale Benutzer nicht', [$e['oidcUsernameClaim'], $e['oidcCreateUser'],
    $e['oidcSync'], $e['oidcAllowAdminUser'], $e['oidcFallback'], $e['oidcAllowRegularUserFallback'], $e['oidcAuthorizationPkce']],
    ['preferred_username', false, false, true, true, false, true]);
// Abmelden nur im CRM: Pocket ID leitet ohne id_token_hint (den EspoCRM nicht mitgibt) nicht zurück, man bliebe in
// der Pocket-ID-Oberfläche hängen. Die nächste Anmeldung verlangt trotzdem den Passkey (prompt=login).
check('Abmelden nur im CRM, nächste Anmeldung mit Passkey', [$e['oidcLogoutUrl'], $e['oidcAuthorizationPrompt']], [null, 'login']);

// Pocket ID mit INTERNAL_APP_URL nennt für Token, Benutzerinfo und Schlüssel die Adresse im Docker-Netz (für paperless);
// EspoCRM läuft auf dem Rechner und braucht dort die Adresse des Ausstellers
$intern = Oidc::einstellungen(['token_endpoint' => 'http://pocket-id:1411/api/oidc/token', 'userinfo_endpoint' => 'http://pocket-id:1411/api/oidc/userinfo',
    'jwks_uri' => 'http://pocket-id:1411/.well-known/jwks.json'] + $discovery, 'c', 's');
check('interne Docker-Adressen auf die des Ausstellers umgesetzt', [$intern['oidcTokenEndpoint'], $intern['oidcUserInfoEndpoint'], $intern['oidcJwksEndpoint'],
    $intern['oidcAuthorizationEndpoint']], ['http://localhost:1411/api/oidc/token', 'http://localhost:1411/api/oidc/userinfo',
    'http://localhost:1411/.well-known/jwks.json', 'http://localhost:1411/authorize']);

try {
    Oidc::einstellungen(['issuer' => 'http://localhost:1411'], 'x', 'y');
    $fehlt = 'angenommen';
} catch (BadRequest $x) {
    $fehlt = 'abgelehnt';
}
check('unvollständiges Discovery-Dokument: abgelehnt', $fehlt, 'abgelehnt');
check('zurück zur Passwort-Anmeldung', Oidc::zurueck(), ['authenticationMethod' => 'Espo']);

$t->ende();
fertig();
