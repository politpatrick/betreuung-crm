/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Rolle in der Akte in den Listen an der Person: Rolle, darunter der Zusatz (z. B. „Hausarzt“ / „Neurologie“).
 */
define('betreuung:views/fields/rolle-in-akte', ['views/fields/varchar'], function (Dep) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends Dep {

        listTemplateContent = `{{{wert}}}`

        data() {
            const rolle = this.model.get('betreuterRolle');
            const zusatz = this.model.get('betreuterZusatz');

            return {...super.data(), wert: (rolle ? esc(rolle) : '<span class="text-muted">–</span>')
                + (zusatz ? `<div class="small text-muted">${esc(zusatz)}</div>` : '')};
        }
    };
});
