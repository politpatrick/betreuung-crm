<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Anmeldung;

use Espo\Core\Exceptions\BadRequest;

/**
 * Anmeldung über Pocket ID (Plan 31, ADR 0020): EspoCRM-Einstellungen aus dem Discovery-Dokument des Anmeldedienstes.
 * Benutzer werden über den Benutzernamen zugeordnet, nicht angelegt; Admins dürfen zusätzlich mit Passwort anmelden
 * (Notausgang, Prüfkonto), normale Benutzer nur über Pocket ID. Angewendet von tools/anmeldung.php.
 */
class Oidc
{
    private const ALGORITHMEN = ['RS256', 'RS384', 'RS512', 'HS256', 'HS384', 'HS512'];

    /**
     * @param array<string, mixed> $discovery Inhalt von /.well-known/openid-configuration
     * @return array<string, mixed>
     * @throws BadRequest
     */
    public static function einstellungen(array $discovery, string $clientId, string $secret): array
    {
        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri'] as $pflicht) {
            if (empty($discovery[$pflicht])) {
                throw new BadRequest("Pocket ID meldet keinen Endpunkt „{$pflicht}“.");
            }
        }

        // INTERNAL_APP_URL: Pocket ID nennt Token, Benutzerinfo und Schlüssel mit der Adresse im Docker-Netz (für paperless);
        // EspoCRM läuft auf dem Rechner und spricht Pocket ID unter der Adresse des Ausstellers an
        $extern = rtrim((string) ($discovery['issuer'] ?? ''), '/');
        $hier = fn (string $url): string => $extern && !str_starts_with($url, $extern . '/')
            ? $extern . (parse_url($url, PHP_URL_PATH) ?? '') : $url;
        $algorithmen = array_values(array_intersect(self::ALGORITHMEN, (array) ($discovery['id_token_signing_alg_values_supported'] ?? ['RS256'])));

        return [
            'authenticationMethod' => 'Oidc',
            'oidcClientId' => $clientId,
            'oidcClientSecret' => $secret,
            'oidcAuthorizationEndpoint' => $hier($discovery['authorization_endpoint']),
            'oidcTokenEndpoint' => $hier($discovery['token_endpoint']),
            'oidcUserInfoEndpoint' => $hier($discovery['userinfo_endpoint']),
            'oidcJwksEndpoint' => $hier($discovery['jwks_uri']),
            'oidcJwtSignatureAlgorithmList' => $algorithmen ?: ['RS256'],
            'oidcScopes' => ['profile', 'email', 'groups'],
            'oidcUsernameClaim' => 'preferred_username',
            'oidcCreateUser' => false,
            'oidcSync' => false,
            'oidcAllowAdminUser' => true,
            'oidcFallback' => true,
            'oidcAllowRegularUserFallback' => false,
            'oidcAuthorizationPkce' => true,
            'oidcAuthorizationPrompt' => 'login',
            // Abmelden nur im CRM: Pocket ID leitet ohne id_token_hint (gibt EspoCRM nicht mit) nicht zurück; die nächste
            // Anmeldung verlangt trotzdem den Passkey (prompt=login)
            'oidcLogoutUrl' => null,
        ];
    }

    /** @return array<string, string> */
    public static function zurueck(): array
    {
        return ['authenticationMethod' => 'Espo'];
    }
}
