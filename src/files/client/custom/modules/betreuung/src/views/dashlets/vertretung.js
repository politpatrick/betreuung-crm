/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Dashlet „Vertretung“ (Plan 14d): laufende Vertretungen, die du übernommen hast, je mit den offenen Aufgaben der
 * vertretenen Person bis zum Ende.
 */
define('betreuung:views/dashlets/vertretung', ['views/dashlets/abstract/base', 'betreuung:views/vertretung/aufgabenliste'],
    function (Base, Liste) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends Base {

        name = 'BetreuungVertretung'
        templateContent = `<div class="bt-vt-dashlet" style="padding: 8px 12px"><span class="text-muted">Lade …</span></div>`

        afterRender() {
            this.actionRefresh();
        }

        actionRefresh() {
            Espo.Ajax.getRequest('Betreuung/vertretung/meine').then(l => this.$el.find('.bt-vt-dashlet').html(l.length
                ? l.map(v => `<p style="margin: 6px 0 4px"><a href="#BetreuungVertretung/view/${esc(v.id)}"><strong>${esc(v.name)}</strong></a></p>
                    ${Liste.html(v.aufgaben)}`).join('')
                : '<span class="text-muted">Du vertrittst gerade niemanden.</span>'));
        }
    };
});
