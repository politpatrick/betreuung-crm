/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seitenkopf eigener Seiten (Posteingang, Organisation, Vorlagen) im selben Aufbau wie bei EspoCRM: farbiges Quadrat
 * des Bereichs (Farbschema, clientDefs.<Bereich>.color), Titel, rechts eine Knopfgruppe in Normalgröße.
 * Seitenkopf.html(view, scope, titel, {zusatz, knoepfe})
 */
define('betreuung:seitenkopf', [], function () {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return {
        /**
         * @param {Object} view
         * @param {string} scope Bereich für die Farbe
         * @param {string} titel
         * @param {{zusatz?: string, knoepfe?: string}} [o] zusatz: HTML hinter dem Titel; knoepfe: HTML der Knöpfe (class="btn btn-default")
         */
        html(view, scope, titel, o = {}) {
            const farbe = view.getMetadata().get(['clientDefs', scope, 'color']);

            return `<div class="page-header"><div class="page-header-row">
                <div class="page-header-column-1"><h3 class="header-title"><div class="header-breadcrumbs"><div class="breadcrumb-item"><span>${farbe
                    ? `<span class="color-icon fas fa-square" style="color: ${esc(farbe)}"></span><span>&nbsp;</span>` : ''}${esc(titel)}${o.zusatz || ''}</span>
                    </div></div></h3></div>
                <div class="page-header-column-2">${o.knoepfe ? `<div class="header-buttons btn-group pull-right bt-kopfknoepfe">${o.knoepfe}</div>` : ''}</div>
            </div></div>`;
        },
    };
});
