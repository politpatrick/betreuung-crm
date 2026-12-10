/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Fehlertexte mit Umlauten: EspoCRM schickt die Meldung einer Ausnahme als rohes UTF-8 im Header „X-Status-Reason“,
 * der Browser liest Header aber als Latin-1 („fÃ¼r“ statt „für“). Beim Lesen dieses Headers zurück nach UTF-8 –
 * nur wenn das gültiges UTF-8 ergibt, sonst bleibt der Text, wie er ist. Beim Start geladen (metadata app/client).
 */
(function () {
    const bisher = XMLHttpRequest.prototype.getResponseHeader;
    const dekodierer = new TextDecoder('utf-8', {fatal: true});

    XMLHttpRequest.prototype.getResponseHeader = function (name) {
        const wert = bisher.call(this, name);

        if (!wert || String(name).toLowerCase() !== 'x-status-reason' || !/[\u0080-ÿ]/.test(wert) || /[^\u0000-ÿ]/.test(wert)) {
            return wert;
        }

        try {
            return dekodierer.decode(Uint8Array.from(wert, z => z.charCodeAt(0)));
        } catch (e) {
            return wert;
        }
    };
})();
