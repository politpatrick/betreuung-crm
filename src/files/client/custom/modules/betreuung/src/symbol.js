/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Symbol eines Eintrags wie im Menü (clientDefs iconClass und color), z. B. vor Beteiligten: Institution oder Kontakt
 * auf einen Blick. Symbole.html(view, 'Account') → <span …>; leer, wenn die Art kein Symbol hat.
 */
define('betreuung:symbol', [], function () {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);

    return {
        html(view, typ) {
            const md = view.getMetadata();
            const icon = md.get(['clientDefs', typ, 'iconClass']);
            const farbe = md.get(['clientDefs', typ, 'color']);

            return icon ? `<span class="${esc(icon)} fa-sm fa-fw" ${farbe ? `style="color: ${esc(farbe)}"` : ''}
                title="${esc(view.translate(typ, 'scopeNames'))}"></span> ` : '';
        },
    };
});
