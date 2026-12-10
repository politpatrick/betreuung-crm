/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Hilfen für die Posteingang-Seite und ihr Formular: HTML escapen, Datum anzeigen, Fehlertext aus der Antwort.
 */
define('betreuung:views/posteingang/hilfen', [], function () {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
        ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    const fmtDate = iso => {
        if (!iso) {
            return '';
        }
        const [y, m, d] = iso.substring(0, 10).split('-');

        return `${d}.${m}.${y}`;
    };

    // HTTP headers arrive as Latin-1; EspoCRM sends UTF-8 (umlauts, arrows) – decode properly.
    const reason = xhr => {
        const raw = xhr && xhr.getResponseHeader ? xhr.getResponseHeader('X-Status-Reason') : null;

        if (!raw) {
            return null;
        }

        try {
            return new TextDecoder('utf-8').decode(Uint8Array.from(raw, c => c.charCodeAt(0)));
        } catch (e) {
            return raw;
        }
    };

    return {esc, fmtDate, reason};
});
