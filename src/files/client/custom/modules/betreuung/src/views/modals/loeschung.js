/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Akte zur Löschung freigeben (Plan 14b, ADR 0018): zeigt, was endgültig gelöscht wird (Einträge, Kontaktpersonen nur
 * dieser Akte, paperless), bietet vorher das Übergabepaket an und löscht erst nach Bestätigung. Danach bleibt nur das
 * Löschprotokoll ohne Namen.
 */
define('betreuung:views/modals/loeschung', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const ARTEN = {BetreuungMerkmal: 'Stammblatt-Zeilen', BetreuungAngabe: 'Angaben', BetreuungZiel: 'Ziele', BetreuungZahlung: 'Zahlungen',
        BetreuungVermoegen: 'Vermögensposten', BetreuungVermoegensstand: 'Vermögensstände', BetreuungBuchung: 'Kontobewegungen',
        BetreuungGenehmigung: 'Genehmigungen', BetreuungAbrechnung: 'Vergütungsabrechnungen', Case: 'Vorgänge', Task: 'Aufgaben',
        Meeting: 'Termine', Call: 'Telefonate', Email: 'E-Mails', Document: 'Dokumente', Contact: 'Kontaktpersonen',
        Note: 'Verlaufseinträge', Attachment: 'Dateien'};

    return class extends ModalView {

        templateContent = `<div class="bt-loeschung"><span class="text-muted">Lade …</span></div>`

        setup() {
            this.headerText = 'Akte zur Löschung freigeben';
            this.buttonList = [
                {name: 'loeschen', label: 'Endgültig löschen', style: 'danger', disabled: true},
                {name: 'cancel', label: 'Abbrechen'},
            ];
        }

        afterRender() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/loeschung`).then(u => this.zeige(u));
        }

        zeige(u) {
            const p = u.person;
            const zeilen = Object.entries(ARTEN).filter(([k]) => u.anzahl[k]).map(([k, l]) => `<li>${esc(l)}: ${u.anzahl[k]}</li>`).join('');
            const pl = u.paperless;
            const paperless = pl.fehler ? `<p class="text-danger">paperless ist nicht erreichbar (${esc(pl.fehler)}). Ohne paperless wird nicht
                    gelöscht – sonst blieben dort die Dokumente.</p>`
                : pl.aktiv ? `<p>paperless: ${pl.loeschen} Dokument(e) endgültig löschen (auch aus dem Papierkorb), bei ${pl.tagEntfernen}
                    Dokument(en) anderer Personen nur den Tag entfernen; danach wird der Tag gelöscht.</p>`
                : '<p class="text-muted">paperless: kein Tag für diese Person.</p>';

            this.$el.find('.bt-loeschung').html(`
                <p><strong>${esc(p.name)}</strong> (Akte ${esc(p.aktennummer)}, ${esc(p.status)}) – Aufbewahrung bis ${datum(p.aufbewahrungBis)}.</p>
                <p>Endgültig gelöscht werden (nicht wiederherstellbar):</p>
                <ul><li>die Akte mit allen Angaben</li>${zeilen}</ul>
                ${u.kontakte.length ? `<p>Kontaktpersonen nur dieser Akte: ${u.kontakte.map(k => esc(k.name)).join(', ')}</p>` : ''}
                ${u.dokumenteBleiben ? `<p>${u.dokumenteBleiben} Dokument(e) gehören auch zu anderen Personen – dort bleibt nur die Verknüpfung weg.</p>` : ''}
                ${paperless}
                <p class="small text-muted">Institutionen im Adressbuch bleiben. Es bleibt ein Löschprotokoll ohne Namen (Aktennummer,
                    Aktenzeichen, Zeitraum, Umfang). In Datensicherungen bleiben die Daten bis zu deren Ablauf.</p>
                <p><a href="?entryPoint=betreuungAktenpaket&id=${encodeURIComponent(this.model.id)}&dokumente=1">Übergabepaket vorher herunterladen</a>
                    <span class="small text-muted">(z. B. für die Herausgabe nach § 1872 BGB, falls noch nicht geschehen)</span></p>
                <div class="checkbox"><label><input type="checkbox" name="bestaetigt" ${pl.fehler ? 'disabled' : ''}>
                    Ich habe geprüft, dass die Akte nicht mehr gebraucht wird, und gebe sie zur endgültigen Löschung frei.</label></div>`);

            this.$el.find('[name="bestaetigt"]').on('change', e => e.currentTarget.checked ? this.enableButton('loeschen') : this.disableButton('loeschen'));
        }

        actionLoeschen() {
            this.disableButton('loeschen');
            Espo.Ui.notify('Lösche …');
            Espo.Ajax.postRequest(`Betreuung/person/${this.model.id}/loeschung`)
                .then(() => {
                    Espo.Ui.success('Akte gelöscht – Nachweis im Löschprotokoll');
                    this.close();
                    this.getRouter().navigate('#Betreuter', {trigger: true});
                })
                .catch(() => this.enableButton('loeschen'));
        }
    };
});
