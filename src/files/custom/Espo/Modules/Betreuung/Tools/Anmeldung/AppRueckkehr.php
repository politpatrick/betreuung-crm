<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Anmeldung;

/**
 * Rückkehr der Mac-App nach der Anmeldung über Pocket ID (ADR 0022). Passkeys gehen in WKWebView nicht; die App führt
 * die Anmeldung deshalb im Systemfenster (ASWebAuthenticationSession) aus und kennzeichnet dafür den state. Pocket ID
 * leitet wie immer auf oauth-callback.php zurück – dieselbe Rücksprung-Adresse, die EspoCRM beim Code-Tausch nennt.
 * Nur mit Kennzeichen geht es von dort an betreuung://, wo die App den Code an das Anmeldefenster im CRM zurückgibt.
 */
class AppRueckkehr
{
    public const KENNZEICHEN = 'betreuung-app.';
    private const ZIEL = 'betreuung://anmeldung';

    /**
     * @param array<string, mixed> $query Parameter des Rücksprungs
     * @return ?string Adresse für die App, sonst null (Anmeldung im Browser)
     */
    public static function ziel(array $query): ?string
    {
        $state = (string) ($query['state'] ?? '');

        if (!str_starts_with($state, self::KENNZEICHEN) || $state === self::KENNZEICHEN) {
            return null;
        }

        $teile = array_filter([
            'code' => $query['code'] ?? null,
            'error' => $query['error'] ?? null,
            'error_description' => $query['error_description'] ?? null,
        ], fn ($wert) => is_string($wert) && $wert !== '');

        if (!isset($teile['code']) && !isset($teile['error'])) {
            return null;
        }

        $teile['state'] = substr($state, strlen(self::KENNZEICHEN));

        return self::ZIEL . '?' . http_build_query($teile, '', '&', PHP_QUERY_RFC3986);
    }
}
