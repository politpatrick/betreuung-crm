/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Übergabebericht“ an der Vertretung (Plan 29): je Akte der vertretenen Person, was die Vertreter:in im Zeitraum
 * getan hat (Aufgaben, Kontaktnachweise, Dokumente, E-Mails, Einschätzungen, Änderungen an der Akte); „Als PDF ablegen“
 * legt den Bericht als Dokument in diesen Akten ab.
 */
define('betreuung:views/vertretung/panels/uebergabe', ['views/record/panels/bottom'], function (BottomPanel) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const SYMBOL = {'Aufgabe angelegt': 'plus', 'Aufgabe erledigt': 'check', Kontaktnachweis: 'handshake', Dokument: 'file-alt',
        'E-Mail gesendet': 'envelope', Einschätzung: 'clipboard-check', 'Akte geändert': 'pen'};

    return class extends BottomPanel {

        templateContent = `<div class="bt-ue-kopf" style="margin-bottom: 8px"></div><div class="bt-ue"><span class="text-muted">Lade …</span></div>`

        setup() {
            super.setup();
            this.buttonList = [{action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'}];
        }

        afterRender() {
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/vertretung/${this.model.id}/uebergabe`)
                .then(b => this.zeigen(b))
                .catch(() => this.$el.find('.bt-ue').html('<span class="text-danger">Der Übergabebericht konnte nicht geladen werden.</span>'));
        }

        zeigen(b) {
            const zeit = utc => this.getDateTime().toDisplay(utc);
            const $kopf = this.$el.find('.bt-ue-kopf').empty();

            $kopf.append(`<span class="text-muted">${b.anzahl} Eintr${b.anzahl === 1 ? 'ag' : 'äge'} in ${b.akten.length} Akte${b.akten.length === 1 ? '' : 'n'}</span> `);
            b.anzahl && this.getAcl().check('Document', 'create') && $kopf.append($('<button type="button" class="btn btn-default btn-sm" style="margin-left: 8px">')
                .html('<span class="fas fa-file-pdf fa-sm"></span> Als PDF ablegen').on('click', e => this.pdf(e.currentTarget)));

            this.$el.find('.bt-ue').html(b.akten.length ? b.akten.map(a => `<h5 style="margin-top: 12px">
                <a href="#Betreuter/view/${esc(a.personId)}">${esc(a.name)}</a>${a.aktenzeichen ? ` <span class="text-muted">Az. ${esc(a.aktenzeichen)}</span>` : ''}</h5>
                <table class="table table-condensed"><tbody>${a.eintraege.map(x => `<tr><td style="width: 1%; white-space: nowrap">${esc(zeit(x.datum))}</td>
                    <td style="width: 1%; white-space: nowrap"><span class="fas fa-${SYMBOL[x.art] || 'circle'} fa-sm fa-fw"></span> ${esc(x.art)}</td>
                    <td>${x.typ === 'Note' ? esc(x.text) : `<a href="#${esc(x.typ)}/view/${esc(x.id)}">${esc(x.text)}</a>`}</td></tr>`).join('')}</tbody></table>`).join('')
                : '<span class="text-muted">In der Vertretung wurde in den Akten (noch) nichts erfasst.</span>');
        }

        pdf(knopf) {
            knopf.disabled = true;
            Espo.Ui.notify('PDF wird erstellt …');
            Espo.Ajax.postRequest(`Betreuung/vertretung/${this.model.id}/uebergabe`, {}).then(r => {
                Espo.Ui.notify(false);
                Espo.Ui.success('Übergabebericht als Dokument abgelegt');
                this.getRouter().navigate(`#Document/view/${r.dokumentId}`, {trigger: true});
            }).catch(() => knopf.disabled = false);
        }
    };
});
