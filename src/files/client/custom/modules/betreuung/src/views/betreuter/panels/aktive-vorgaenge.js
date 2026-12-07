/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seitenpanel „Aktive Vorgänge“ an der betreuten Person: alle nicht abgeschlossenen Vorgänge (Themen der Akte) mit
 * Vorgangsart und Institution; „+“ öffnet „Vorgänge aus Stammdaten“.
 */
define('betreuung:views/betreuter/panels/aktive-vorgaenge', ['views/record/panels/side'], function (SidePanel) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends SidePanel {

        templateContent = `<div class="bt-av"><span class="text-muted">Lade …</span></div>
            <style>.bt-av .bt-av-z { padding: 3px 0; } .bt-av .bt-sub { font-size: 12px; opacity: .75; }</style>`

        setup() {
            super.setup();
            this.buttonList = this.getAcl().check('Case', 'create') && this.getAcl().checkScope('BetreuungStandardvorgang') ? [
                {action: 'ausStammdaten', title: 'Vorgänge aus Stammdaten', iconHtml: '<span class="fas fa-plus"></span>'},
            ] : [];
            this.listenTo(this.model, 'update-all bt-aufgaben', () => this.isRendered() && this.laden());
        }

        afterRender() {
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        actionAusStammdaten() {
            this.createView('vorgaengeAusStammdaten', 'betreuung:views/modals/vorgaenge-aus-stammdaten', {
                personId: this.model.id,
                nachher: () => this.laden(),
            }, v => v.render());
        }

        laden() {
            Espo.Ajax.getRequest('Case', {
                select: 'name,status,vorgangsart,accountName,accountId',
                orderBy: 'name',
                order: 'asc',
                maxSize: 100,
                where: [{type: 'equals', attribute: 'betreuterId', value: this.model.id},
                    {type: 'notEquals', attribute: 'status', value: 'Abgeschlossen'}],
            }).then(r => this.zeige(r.list))
                .catch(() => this.$el.find('.bt-av').html('<span class="text-muted">Vorgänge nicht verfügbar.</span>'));
        }

        zeige(liste) {
            this.$el.find('.bt-av').html(liste.length ? liste.map(c => `<div class="bt-av-z">
                    <a href="#Case/view/${esc(c.id)}"><span class="fas fa-briefcase fa-sm"></span> ${esc(c.name)}</a>
                    ${c.status === 'Ruhend' ? '<span class="label label-default">ruhend</span>' : ''}
                    <div class="bt-sub">${[c.vorgangsart, c.accountName].filter(Boolean).map(esc).join(' · ')}</div></div>`).join('')
                : '<span class="text-muted">Keine aktiven Vorgänge.</span>');
        }
    };
});
