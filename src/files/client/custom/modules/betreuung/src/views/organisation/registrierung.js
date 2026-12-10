/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Reiter „Registrierung“ der Seite Organisation: je Registrierung (BtOG) Stammbehörde, Vergütungsstufe und die Fristen
 * (Nachweise alle drei Jahre, Berufshaftpflicht, Sachkunde, VBVG-Ergebnis) – rot, wenn fällig oder überschritten, gelb
 * in den Wochen davor –, offene Mitteilungen an die Stammbehörde und die letzten Mitteilungen. Erfassen und Bearbeiten
 * öffnen die gewohnten Masken.
 */
define('betreuung:views/organisation/registrierung', ['view', 'helpers/record-modal'], function (View, RecordModal) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.substring(0, 10).split('-').reverse().join('.') : '';
    const heute = () => new Date().toLocaleDateString('sv-SE');
    const plusTage = (tage) => { const d = new Date(); d.setDate(d.getDate() + tage); return d.toLocaleDateString('sv-SE'); };

    /** Frist bewerten: rot ab Fälligkeit, gelb im Vorlauf. */
    const ampel = (bis, vorlaufTage) => !bis ? '' : bis <= heute() ? 'text-danger' : bis <= plusTage(vorlaufTage) ? 'text-warning' : '';

    return class extends View {

        templateContent = `
            <div class="bt-reg-kopf" style="margin-bottom: 10px; display: flex; gap: 8px; flex-wrap: wrap"></div>
            <div class="bt-reg"><span class="text-muted">Lade …</span></div>
            <style>.bt-reg .bt-raster { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px 24px; }
                .bt-reg h6 { margin: 0 0 4px; text-transform: uppercase; font-size: 11px; opacity: .7; }
                .bt-reg .bt-frist { display: flex; justify-content: space-between; gap: 8px; }
                .bt-reg .bt-voll { grid-column: 1 / -1; }</style>`

        afterRender() {
            this.laden();
        }

        async laden() {
            const acl = this.getAcl();
            const [reg, mit] = await Promise.all([
                Espo.Ajax.getRequest('BetreuungRegistrierung', {maxSize: 50, orderBy: 'name'}),
                acl.checkScope('BetreuungMitteilung') ? Espo.Ajax.getRequest('BetreuungMitteilung', {maxSize: 200, orderBy: 'createdAt', order: 'desc'})
                    : Promise.resolve({list: []}),
            ]);

            const $kopf = this.$el.find('.bt-reg-kopf').empty();

            acl.check('BetreuungRegistrierung', 'create') && $kopf.append($('<button type="button" class="btn btn-default btn-sm">')
                .html('<span class="fas fa-plus fa-sm"></span> Registrierung anlegen').on('click', () => this.neu('BetreuungRegistrierung', {})));
            $kopf.append(`<a class="btn btn-text btn-sm" href="#BetreuungRegistrierung">Liste öffnen</a>`);

            if (!reg.list.length) {
                this.$el.find('.bt-reg').html('<p class="text-muted">Noch keine Registrierung erfasst. Die Registrierung als berufliche '
                    + 'Betreuerin bzw. beruflicher Betreuer (§§ 23–25 BtOG) liefert die Fristen für Nachweise, Haftpflicht und Mitteilungen.</p>');

                return;
            }

            this.$el.find('.bt-reg').html(reg.list.map(r => this.karte(r, mit.list.filter(m => m.registrierungId === r.id))).join(''));
            this.$el.find('[data-mitteilung]').on('click', e => this.neu('BetreuungMitteilung',
                {registrierungId: e.currentTarget.dataset.mitteilung, registrierungName: e.currentTarget.dataset.name}));
        }

        karte(r, mitteilungen) {
            const stufe = r.vbvgEinstufung ? this.getLanguage().translateOption(r.vbvgEinstufung, 'vbvgEinstufung', 'BetreuungRegistrierung') : '–';
            const frist = (label, bis, vorlauf, zusatz = '') => `<div class="bt-frist ${ampel(bis, vorlauf)}"><span>${label}${zusatz}</span>
                <span>${bis ? datum(bis) : '–'}</span></div>`;
            const offen = mitteilungen.filter(m => m.eingetretenAm && !m.mitgeteiltAm);
            const letzte = mitteilungen.filter(m => m.mitgeteiltAm).slice(0, 5);
            const darfMitteilen = this.getAcl().check('BetreuungMitteilung', 'create');

            return `<div class="panel panel-default"><div class="panel-heading" style="display: flex; justify-content: space-between; align-items: center">
                    <a href="#BetreuungRegistrierung/view/${esc(r.id)}"><b>${esc(r.name)}</b></a>
                    ${darfMitteilen ? `<button type="button" class="btn btn-default btn-xs" data-mitteilung="${esc(r.id)}" data-name="${esc(r.name)}">
                        <span class="fas fa-paper-plane fa-sm"></span> Mitteilung erfassen</button>` : ''}</div>
                <div class="panel-body"><div class="bt-raster">
                    <div><h6>Registrierung</h6>
                        <div>Stammbehörde: ${r.stammbehoerdeId ? `<a href="#Account/view/${esc(r.stammbehoerdeId)}">${esc(r.stammbehoerdeName)}</a>` : '–'}</div>
                        <div>Registriert am: ${datum(r.registriertAm) || '–'}${r.aktenzeichen ? ' · Az. ' + esc(r.aktenzeichen) : ''}</div>
                        <div>Vergütungsstufe: ${esc(stufe)}</div></div>
                    <div><h6>Fristen</h6>
                        ${frist('Nachweise vorlegen', r.naechsteVorlageBis, 42)}
                        ${frist('Berufshaftpflicht', r.haftpflichtBis, 28)}
                        ${r.sachkundeVorlaeufig && !r.sachkundeNachgewiesenAm ? '<div class="text-warning">Sachkunde noch nicht vollständig nachgewiesen</div>' : ''}
                        ${r.vbvgFeststellungAm && !r.vbvgMitgeteiltAm ? '<div class="text-danger">VBVG-Ergebnis noch nicht mitgeteilt</div>' : ''}</div>
                    <div class="bt-voll"><h6>Mitteilungen an die Stammbehörde</h6>
                        ${offen.map(m => `<div class="text-danger"><span class="fas fa-triangle-exclamation fa-sm"></span>
                            <a class="text-danger" href="#BetreuungMitteilung/view/${esc(m.id)}">${esc(m.name)}</a> – noch nicht mitgeteilt</div>`).join('')}
                        ${letzte.map(m => `<div><a href="#BetreuungMitteilung/view/${esc(m.id)}">${esc(m.anlass)}</a>
                            <span class="text-muted">mitgeteilt ${datum(m.mitgeteiltAm)}</span></div>`).join('')}
                        ${!offen.length && !letzte.length ? '<span class="text-muted">keine</span>' : ''}</div>
                </div></div></div>`;
        }

        async neu(entityType, attributes) {
            await new RecordModal().showCreate(this, {entityType, attributes, afterSave: () => this.laden()});
        }
    };
});
