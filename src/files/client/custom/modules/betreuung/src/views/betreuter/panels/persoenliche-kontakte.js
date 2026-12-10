/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Persönliche Kontakte“ an der betreuten Person (eigener Reiter, Plan 25): alle Kontaktnachweise – Hausbesuche,
 * Termine, Telefonate, Aktennotizen – an der Person und ihren Vorgängen, neueste zuerst; Filter „mit der Person“
 * (zählt für den letzten Kontakt und Bericht 6.1), „für die Person“ (mit Dritten, Bericht 6.2) und Aktennotizen.
 * Schnellerfassung legt einen stattgefundenen Kontaktnachweis mit Art und „mit wem“ vorbelegt an.
 */
define('betreuung:views/betreuter/panels/persoenliche-kontakte', ['views/record/panels/bottom', 'helpers/record-modal', 'betreuung:symbol', 'moment'],
    function (BottomPanel, RecordModal, Symbole, moment) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const SYMBOL = {Hausbesuch: 'house', Telefonat: 'phone', Aktennotiz: 'note-sticky', Video: 'video', Schriftlich: 'envelope',
        'Klinik/Heim': 'hospital', 'Im Büro': 'building', Begleitung: 'person-walking', Erstgespräch: 'comments'};
    const FILTER = [['alle', 'Alle'], ['mit', 'Mit der Person'], ['fuer', 'Für die Person'], ['notiz', 'Aktennotizen']];
    /** Schnellerfassung: Beschriftung, Art, mit wem, Dauer in Minuten */
    const SCHNELL = [['Hausbesuch', 'Hausbesuch', 'mit der Person', 60], ['Telefonat', 'Telefonat', 'mit der Person', 10],
        ['Telefonat für die Person', 'Telefonat', 'für die Person', 10], ['Aktennotiz', 'Aktennotiz', 'mit der Person', 0]];

    return class extends BottomPanel {

        templateContent = `
            <div class="bt-pk-kopf" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px">
                <div class="btn-group bt-pk-filter"></div><div class="bt-pk-neu" style="display: flex; flex-wrap: wrap; gap: 4px"></div></div>
            <div class="bt-pk"><span class="text-muted">Lade …</span></div>
            <style>.bt-pk table { margin-bottom: 0; } .bt-pk td { vertical-align: top; } .bt-pk .bt-sub { font-size: 12px; opacity: .75; }
                .bt-pk .bt-zeit { white-space: nowrap; width: 1%; } .bt-pk tr.bt-geplant { opacity: .6; }</style>`

        setup() {
            super.setup();
            this.filter = 'alle';
            this.buttonList = [{action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'}];
        }

        afterRender() {
            this.$el.find('.bt-pk-filter').html(FILTER.map(([w, l]) =>
                `<button type="button" class="btn btn-default btn-sm${w === this.filter ? ' active' : ''}" data-filter="${w}">${l}</button>`).join(''))
                .on('click', 'button', e => {
                    this.filter = e.currentTarget.dataset.filter;
                    this.$el.find('.bt-pk-filter button').removeClass('active').filter(`[data-filter="${this.filter}"]`).addClass('active');
                    this.laden();
                });

            if (this.getAcl().check('Meeting', 'create')) {
                this.$el.find('.bt-pk-neu').html(SCHNELL.map(([l, art], i) => `<button type="button" class="btn btn-default btn-sm" data-neu="${i}">
                    <span class="fas fa-${SYMBOL[art] || 'plus'} fa-sm"></span> ${esc(l)}</button>`).join(''))
                    .on('click', 'button', e => this.neu(SCHNELL[e.currentTarget.dataset.neu]));
            }

            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/kontaktnachweise`, {filter: this.filter})
                .then(r => this.zeigen(r.list))
                .catch(() => this.$el.find('.bt-pk').html('<span class="text-muted">Keine Berechtigung für Kontaktnachweise.</span>'));
        }

        zeigen(liste) {
            if (!liste.length) {
                this.$el.find('.bt-pk').html('<span class="text-muted">Keine Einträge.</span>');

                return;
            }

            this.$el.find('.bt-pk').html(`<table class="table table-condensed"><tbody>${liste.map(z => `
                <tr class="${z.status === 'Planned' ? 'bt-geplant' : ''}">
                    <td class="bt-zeit">${datum(z.datum)}<div class="bt-sub">${esc(z.uhrzeit)}${z.status === 'Planned' ? ' · geplant' : ''}</div></td>
                    <td><span class="fas fa-${SYMBOL[z.art] || 'handshake'} fa-sm fa-fw" title="${esc(z.art)}"></span>
                        <a href="#${esc(z.typ)}/view/${esc(z.id)}">${esc(z.name)}</a>
                        <div class="bt-sub">${esc(z.art)}${z.mitWem === 'für die Person' ? ' · für die Person' : ''}${z.partner
                            ? ` · ${Symbole.html(this, z.partnerTyp)}<a href="#${esc(z.partnerTyp)}/view/${esc(z.partnerId)}">${esc(z.partner)}</a>` : ''}
                            ${z.vorgang ? ' · Vorgang ' + esc(z.vorgang) : ''}${z.ort ? ' · ' + esc(z.ort) : ''}</div></td>
                </tr>`).join('')}</tbody></table>`);
        }

        async neu([name, art, mitWem, minuten]) {
            const start = moment.utc().seconds(0);

            await new RecordModal().showCreate(this, {
                entityType: 'Meeting',
                attributes: {
                    name: name === 'Telefonat für die Person' ? 'Telefonat' : name, kontaktart: art, mitWem, status: 'Held',
                    dateStart: start.format('YYYY-MM-DD HH:mm:ss'), dateEnd: start.clone().add(minuten, 'minutes').format('YYYY-MM-DD HH:mm:ss'),
                    parentType: 'Betreuter', parentId: this.model.id, parentName: this.model.get('name'),
                    assignedUserId: this.getUser().id, assignedUserName: this.getUser().get('name'),
                    ...(mitWem === 'für die Person' ? {gespraechspartnerType: 'Account'} : {}),
                },
                afterSave: () => {
                    this.laden();
                    this.model.fetch();
                },
            });
        }
    };
});
