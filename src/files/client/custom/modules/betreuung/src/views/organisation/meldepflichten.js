/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Reiter „Meldepflichten“ der Seite Organisation: halbjährliche Bestandsmeldung an die Stammbehörde (§ 25 Abs. 1 BtOG) –
 * offene Meldungen mit Fälligkeit, „Bestandsliste erstellen“ (Stichtag oder Zeitraum) und der Verlauf der erledigten
 * Meldungen (Mitteilungen „Bestandsmeldung“).
 */
define('betreuung:views/organisation/meldepflichten', ['view'], function (View) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.substring(0, 10).split('-').reverse().join('.') : '';
    const MELDUNG = 'Meldung an die Stammbehörde';

    return class extends View {

        templateContent = `
            <p class="text-muted">Änderungen im Bestand der geführten Betreuungen meldet die berufliche Betreuerin alle sechs Monate
                der Stammbehörde (§ 25 Abs. 1 BtOG). Die Bestandsliste zeigt alle Betreuungen zum Stichtag bzw. im Zeitraum mit
                Aktenzeichen, Gericht, Beginn und Ende.</p>
            <div style="margin-bottom: 12px"><button type="button" class="btn btn-default" data-name="liste">
                <span class="fas fa-clipboard-list"></span> Bestandsliste erstellen</button></div>
            <div class="row"><div class="col-sm-6"><h5>Offene Meldungen</h5><div class="bt-offen"><span class="text-muted">Lade …</span></div></div>
                <div class="col-sm-6"><h5>Abgegebene Meldungen</h5><div class="bt-verlauf"><span class="text-muted">Lade …</span></div></div></div>`

        afterRender() {
            this.$el.find('[data-name="liste"]').on('click', () =>
                this.createView('bestandsliste', 'betreuung:views/bestandsliste/modal', {}, v => v.render()));
            this.laden();
        }

        async laden() {
            const offen = this.getAcl().checkScope('Task') ? await Espo.Ajax.getRequest('Task', {maxSize: 20, orderBy: 'dateEnd', order: 'asc',
                where: [{type: 'equals', attribute: 'fristart', value: MELDUNG}, {type: 'notIn', attribute: 'status', value: ['Completed', 'Canceled']}]})
                : {list: []};
            const verlauf = this.getAcl().checkScope('BetreuungMitteilung') ? await Espo.Ajax.getRequest('BetreuungMitteilung', {maxSize: 20,
                orderBy: 'mitgeteiltAm', order: 'desc', where: [{type: 'equals', attribute: 'anlass', value: 'Bestandsmeldung'}]}) : {list: []};

            this.$el.find('.bt-offen').html(offen.list.length ? offen.list.map(t => `<div><a href="#Task/view/${esc(t.id)}">${esc(t.name)}</a>
                <span class="${(t.dateEndDate || '') <= new Date().toLocaleDateString('sv-SE') ? 'text-danger' : 'text-muted'}">fällig ${datum(t.dateEndDate)}</span>
                ${t.assignedUserName ? `<span class="text-muted">· ${esc(t.assignedUserName)}</span>` : ''}</div>`).join('')
                : '<span class="text-muted">keine – die nächste entsteht mit der Registrierung bzw. nach der letzten Meldung</span>');
            this.$el.find('.bt-verlauf').html(verlauf.list.length ? verlauf.list.map(m => `<div><a href="#BetreuungMitteilung/view/${esc(m.id)}">
                ${datum(m.mitgeteiltAm)}</a> ${m.assignedUserName ? `<span class="text-muted">· ${esc(m.assignedUserName)}</span>` : ''}</div>`).join('')
                : '<span class="text-muted">noch keine erfasst – eine erledigte Aufgabe „Meldung an die Stammbehörde“ erscheint hier</span>');
        }
    };
});
