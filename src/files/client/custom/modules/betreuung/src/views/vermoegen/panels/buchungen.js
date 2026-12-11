/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Kontobewegungen“ am Vermögensposten (Plan 2c.14): Buchungen im Zeitraum mit Bestand am Anfang und Ende,
 * Kategorie per Klick ändern, Kontoauszug importieren (CAMT/CSV; unbekannte CSV: Spalten zuordnen). Bei der Barkasse
 * Buchungen von Hand (mit Beleg) und Quittung als PDF.
 */
define('betreuung:views/vermoegen/panels/buchungen', ['views/record/panels/bottom', 'betreuung:suchauswahl', 'betreuung:datum-eingabe',
    'betreuung:symbol'], function (BottomPanel, Suche, Datum, Symbole) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const euro = b => Number(b || 0).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const heute = () => new Date().toLocaleDateString('sv-SE');
    const ZIELE = [['datum', 'Buchungstag *'], ['betrag', 'Betrag *'], ['gegenseite', 'Empfänger/Auftraggeber'], ['zweck', 'Verwendungszweck'],
        ['iban', 'IBAN Gegenseite'], ['valuta', 'Wertstellung']];
    const datei64 = f => new Promise((ok, fehler) => {
        const r = new FileReader();
        r.onload = () => ok(String(r.result).split(',')[1]);
        r.onerror = fehler;
        r.readAsDataURL(f);
    });

    return class extends BottomPanel {

        templateContent = `
            <div class="bt-bu-kopf" style="margin-bottom: 8px; display: flex; flex-wrap: wrap; align-items: center; gap: 12px">
                <label class="btn btn-default btn-sm hidden" data-name="import" style="margin: 0; font-weight: normal">
                    <span class="fas fa-file-import"></span> Kontoauszug importieren
                    <input type="file" accept=".xml,.csv,.txt" style="display: none"></label>
                <button type="button" class="btn btn-default btn-sm hidden" data-name="kasse"><span class="fas fa-plus"></span> Kassenbuchung</button>
                <label class="small" style="font-weight: normal; margin: 0">von <input type="date" class="form-control input-sm" name="von"
                    style="display: inline-block; width: auto"></label>
                <label class="small" style="font-weight: normal; margin: 0">bis <input type="date" class="form-control input-sm" name="bis"
                    style="display: inline-block; width: auto"></label>
                <label class="small" style="font-weight: normal; margin: 0"><input type="checkbox" name="ohne"> nur ohne Kategorie</label>
            </div>
            <div class="bt-bu-formular"></div>
            <div class="bt-bu"><span class="text-muted">Lade …</span></div>
            <style>.bt-bu .bt-betrag { text-align: right; white-space: nowrap; } .bt-bu .bt-sub { font-size: 12px; opacity: .75; }
                .bt-bu .bt-minus { color: var(--state-danger-text); } .bt-bu td.bt-kat { width: 26%; } .bt-bu td.bt-aktion { width: 1%; white-space: nowrap; }</style>`

        setup() {
            Datum.einrichten(this);
            super.setup();
            this.von = new Date().getFullYear() + '-01-01';
            this.bis = heute();
            this.ohne = false;
            this.kategorien = (this.getMetadata().get(['entityDefs', 'BetreuungBuchung', 'fields', 'kategorie', 'options']) || []).filter(Boolean);
            this.buttonList = [{action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'}];
        }

        afterRender() {
            const $k = this.$el.find('.bt-bu-kopf');

            $k.find('[name="von"]').val(this.von).on('change', e => { this.von = e.currentTarget.value || this.von; this.laden(); });
            $k.find('[name="bis"]').val(this.bis).on('change', e => { this.bis = e.currentTarget.value || this.bis; this.laden(); });
            $k.find('[name="ohne"]').on('change', e => { this.ohne = e.currentTarget.checked; this.zeige(); });
            $k.find('[data-name="import"] input').on('change', e => {
                const f = e.currentTarget.files[0];

                e.currentTarget.value = '';
                f && datei64(f).then(d => { this.datei = d; this.importieren({}); });
            });
            $k.find('[data-name="kasse"]').on('click', () => this.kassenFormular());
            this.$el.find('.bt-bu').on('click', '[data-kat]', e => this.kategorieWaehlen(e.currentTarget))
                .on('click', '[data-quittung]', e => this.quittung(e.currentTarget))
                .on('click', '[data-iban]', e => this.ibanZuordnen(e.currentTarget.dataset.iban, e.currentTarget.dataset.typ));
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/vermoegen/${this.model.id}/buchungen`, {von: this.von, bis: this.bis})
                .then(r => { this.daten = r; this.zeige(); })
                .catch(() => this.$el.find('.bt-bu').html('<span class="text-danger">Kontobewegungen konnten nicht geladen werden.</span>'));
        }

        zeige() {
            const r = this.daten;

            if (!r) {
                return;
            }

            this.$el.find('[data-name="import"]').toggleClass('hidden', !r.darfBuchen || r.kasse);
            this.$el.find('[data-name="kasse"]').toggleClass('hidden', !r.darfBuchen || !r.kasse);

            const liste = r.buchungen.filter(b => !this.ohne || !b.kategorie);
            const ein = r.buchungen.filter(b => b.betrag > 0).reduce((s, b) => s + b.betrag, 0);
            const aus = r.buchungen.filter(b => b.betrag < 0).reduce((s, b) => s - b.betrag, 0);
            const ohne = r.buchungen.filter(b => !b.kategorie).length;

            this.$el.find('.bt-bu').html(`<p class="small">Bestand ${datum(this.von)}: <strong>${euro(r.anfang)} €</strong> ·
                    Eingänge ${euro(ein)} € · Ausgänge ${euro(aus)} € · Bestand ${datum(this.bis)}: <strong>${euro(r.ende)} €</strong>
                    ${ohne ? ` · <span class="label label-warning">${ohne} ohne Kategorie</span>` : ''}</p>
                ${liste.length ? `<table class="table table-condensed"><thead><tr><th>Datum</th><th>Empfänger/Auftraggeber, Zweck</th>
                    <th class="bt-betrag">Betrag</th><th>Kategorie</th><th></th></tr></thead><tbody>
                    ${liste.map(b => `<tr><td style="white-space: nowrap">${datum(b.datum)}</td>
                        <td><a href="#BetreuungBuchung/view/${esc(b.id)}">${esc(b.gegenseite || b.zweck.slice(0, 60) || 'Buchung')}</a>
                            ${b.gegenseite && b.zweck ? `<div class="bt-sub">${esc(b.zweck)}</div>` : ''}
                            ${b.zahlungName ? `<div class="bt-sub"><span class="fas fa-repeat"></span> ${esc(b.zahlungName)}</div>` : ''}
                            ${b.partnerId ? `<div class="bt-sub">${Symbole.html(this, b.partnerTyp)}<a href="#${esc(b.partnerTyp)}/view/${esc(b.partnerId)}">${esc(b.partnerName)}</a></div>`
                                : b.iban && b.darf ? `<div class="bt-sub">${esc(b.iban.replace(/(.{4})/g, '$1 ').trim())} – zuordnen:
                                    <a role="button" data-iban="${esc(b.iban)}" data-typ="Account">Institution</a> ·
                                    <a role="button" data-iban="${esc(b.iban)}" data-typ="Contact">Kontakt</a></div>` : ''}</td>
                        <td class="bt-betrag ${b.betrag < 0 ? 'bt-minus' : ''}">${euro(b.betrag)} €</td>
                        <td class="bt-kat">${b.darf ? `<a role="button" data-kat="${esc(b.id)}" data-wert="${esc(b.kategorie)}">${b.kategorie
                            ? esc(b.kategorie) : '<span class="label label-warning">zuordnen</span>'}</a>` : esc(b.kategorie)}</td>
                        <td class="bt-aktion">${b.belegId ? `<a href="#Document/view/${esc(b.belegId)}" title="${esc(b.belegName)}">
                                <span class="fas fa-paperclip"></span></a>`
                            : r.kasse && b.darf ? `<button type="button" class="btn btn-default btn-xs" data-quittung="${esc(b.id)}">Quittung</button>` : ''}</td></tr>`).join('')}
                    </tbody></table>` : '<span class="text-muted">Keine Buchungen im Zeitraum.</span>'}`);
        }

        /** Unbekannte IBAN an eine Institution bzw. einen Kontakt hängen; alle Buchungen mit dieser IBAN bekommen die Gegenseite. */
        ibanZuordnen(iban, typ) {
            this.createView('ibanZiel', 'views/modals/select-records', {
                entityType: typ, multiple: false, createButton: false,
                headerText: `IBAN ${iban.replace(/(.{4})/g, '$1 ').trim()} zuordnen`,
                onSelect: models => models[0] && Espo.Ajax.postRequest('Betreuung/iban/zuordnen', {iban, typ, id: models[0].id}).then(r => {
                    Espo.Ui.success(`IBAN bei ${models[0].get('name')} hinterlegt – ${r.buchungen} Buchung${r.buchungen === 1 ? '' : 'en'} zugeordnet`);
                    this.laden();
                }),
            }, v => v.render());
        }

        kategorieWaehlen(a) {
            const $td = $(a).closest('td');
            const sel = $(`<select class="form-control input-sm"><option value="">– ohne –</option>${this.kategorien
                .map(k => `<option${k === a.dataset.wert ? ' selected' : ''}>${esc(k)}</option>`).join('')}</select>`);

            $td.html(sel);
            Suche.init(sel.get(0));
            $td.find('input').trigger('focus');
            sel.on('change', () => Espo.Ajax.putRequest(`BetreuungBuchung/${a.dataset.kat}`, {kategorie: sel.val()})
                .then(() => { this.daten.buchungen.find(b => b.id === a.dataset.kat).kategorie = sel.val(); this.zeige(); }));
            $td.find('input').on('blur', () => setTimeout(() => $td.find('select').length && this.zeige(), 300));
        }

        importieren(zuordnung) {
            Espo.Ui.notify('Lese Kontoauszug …');
            Espo.Ajax.postRequest(`Betreuung/vermoegen/${this.model.id}/import`, {datei: this.datei, zuordnung}).then(r => {
                Espo.Ui.notify(false);

                if (r.braucheZuordnung) {
                    this.zuordnungFormular(r);

                    return;
                }

                this.$el.find('.bt-bu-formular').empty();
                Espo.Ui.success(`${r.neu} neue Buchung(en)` + (r.doppelt ? `, ${r.doppelt} schon vorhanden` : '')
                    + (r.ohneKategorie ? `, ${r.ohneKategorie} ohne Kategorie` : '') + (r.saldo ? ` · Kontostand ${r.saldo}` : ''), {closeButton: true});
                this.laden();
            });
        }

        zuordnungFormular(r) {
            const $f = this.$el.find('.bt-bu-formular');

            $f.html(`<div class="panel panel-default" style="padding: 12px"><p><strong>Spalten zuordnen</strong> – das Format dieser Datei
                    kenne ich nicht. Die Zuordnung wird für dieses Konto gemerkt.</p>
                <div class="row">${ZIELE.map(([f, l]) => `<div class="col-sm-4 form-group"><label>${l}</label>
                    <select class="form-control input-sm" name="${f}"><option value="">–</option>${r.spalten.map(s =>
                        `<option>${esc(s)}</option>`).join('')}</select></div>`).join('')}</div>
                <div style="overflow-x: auto"><table class="table table-condensed small"><thead><tr>${r.spalten.map(s => `<th>${esc(s)}</th>`).join('')}</tr></thead>
                    <tbody>${r.beispiel.map(z => `<tr>${z.map(w => `<td>${esc(w)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>
                <button type="button" class="btn btn-primary btn-sm" data-weiter>Importieren</button>
                <button type="button" class="btn btn-default btn-sm" data-abbruch>Abbrechen</button></div>`);
            $f.find('select').each((i, el) => Suche.init(el));
            $f.find('[data-abbruch]').on('click', () => $f.empty());
            $f.find('[data-weiter]').on('click', () => {
                const z = {};

                ZIELE.forEach(([n]) => { const v = $f.find(`select[name="${n}"]`).val(); v && (z[n] = v); });
                z.datum && z.betrag ? this.importieren(z) : Espo.Ui.warning('Buchungstag und Betrag zuordnen.');
            });
        }

        kassenFormular() {
            const $f = this.$el.find('.bt-bu-formular');

            $f.html(`<div class="panel panel-default" style="padding: 12px"><div class="row">
                    <div class="col-sm-3 form-group"><label>Datum</label><input type="date" class="form-control input-sm" name="datum" value="${heute()}"></div>
                    <div class="col-sm-3 form-group"><label>Art</label><div>
                        <label class="radio-inline"><input type="radio" name="art" value="-1" checked> Ausgabe</label>
                        <label class="radio-inline"><input type="radio" name="art" value="1"> Einnahme</label></div></div>
                    <div class="col-sm-3 form-group"><label>Betrag (€)</label><input type="number" step="0.01" min="0" class="form-control input-sm" name="betrag"></div>
                    <div class="col-sm-3 form-group"><label>Empfänger / von</label><input class="form-control input-sm" name="gegenseite"
                        placeholder="leer: betreute Person"></div></div>
                <div class="row"><div class="col-sm-6 form-group"><label>Zweck</label><input class="form-control input-sm" name="zweck"></div>
                    <div class="col-sm-6 form-group"><label>Kategorie</label><select class="form-control input-sm" name="kategorie">
                        <option value="">– ohne –</option>${this.kategorien.map(k => `<option>${esc(k)}</option>`).join('')}</select></div></div>
                <div class="form-group"><label style="font-weight: normal"><span class="fas fa-paperclip"></span> Beleg (Foto/PDF, optional)
                    <input type="file" accept="image/*,application/pdf" name="beleg"></label></div>
                <button type="button" class="btn btn-primary btn-sm" data-speichern>Buchen</button>
                <button type="button" class="btn btn-default btn-sm" data-abbruch>Abbrechen</button></div>`);
            Suche.init($f.find('select[name="kategorie"]').get(0));
            $f.find('[data-abbruch]').on('click', () => $f.empty());
            $f.find('[data-speichern]').on('click', async e => {
                const w = n => $f.find(`[name="${n}"]`).val();
                const betrag = parseFloat(String(w('betrag')).replace(',', '.'));

                if (!w('datum') || !(betrag > 0)) {
                    Espo.Ui.warning('Datum und Betrag angeben.');

                    return;
                }

                e.currentTarget.disabled = true;

                try {
                    const belegId = await this.beleg($f.find('[name="beleg"]').get(0).files[0], w('zweck') || 'Kassenbeleg', w('datum'));

                    await Espo.Ajax.postRequest(`Betreuung/vermoegen/${this.model.id}/kasse`, {datum: w('datum'),
                        betrag: betrag * parseInt($f.find('[name="art"]:checked').val(), 10), zweck: w('zweck'), gegenseite: w('gegenseite'),
                        kategorie: w('kategorie'), belegId});
                    $f.empty();
                    Espo.Ui.success('Gebucht');
                    this.laden();
                } finally {
                    e.currentTarget.disabled = false;
                }
            });
        }

        async beleg(datei, name, tag) {
            if (!datei) {
                return null;
            }

            const a = await Espo.Ajax.postRequest('Attachment', {name: datei.name, type: datei.type || 'application/octet-stream',
                role: 'Attachment', relatedType: 'Document', field: 'file', file: 'data:' + datei.type + ';base64,' + await datei64(datei)});
            const person = this.model.get('betreuterId');
            const d = await Espo.Ajax.postRequest('Document', {name: 'Beleg: ' + name, fileId: a.id, status: 'Active', richtung: 'Eingang',
                dokumentDatum: tag, betreuteIds: person ? [person] : [], betreuteNames: person ? {[person]: this.model.get('betreuterName')} : {}});

            return d.id;
        }

        quittung(btn) {
            btn.disabled = true;
            Espo.Ui.notify('Erstelle Quittung …');
            Espo.Ajax.postRequest(`Betreuung/buchung/${btn.dataset.quittung}/quittung`)
                .then(r => { Espo.Ui.notify(false); window.open(`?entryPoint=download&id=${r.fileId}`, '_blank'); this.laden(); })
                .catch(() => btn.disabled = false);
        }
    };
});
