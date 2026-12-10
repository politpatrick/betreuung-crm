/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Export für die Buchhaltung: Zeitraum, Bezug (Antrag, Festsetzung, Zahlung) und Format wählen; Download als CSV.
 */
define('betreuung:views/modals/buchhaltung', ['views/modal', 'betreuung:datum-eingabe'], function (ModalView, Datum) {

    const jahr = new Date().getFullYear();

    return class extends ModalView {

        templateContent = `
            <div class="form-group"><label>Format</label>
                <div class="radio"><label><input type="radio" name="art" value="uebersicht" checked> Übersicht der Vergütungsabrechnungen
                    <span class="text-muted small">– je Abrechnung eine Zeile mit Daten, Status, Kostenträger und Beträgen</span></label></div>
                <div class="radio"><label><input type="radio" name="art" value="buchungen"> Zahlungseingänge (Buchungsliste)
                    <span class="text-muted small">– je bezahlter Abrechnung und Kostenträger eine Buchung mit Konto/Gegenkonto</span></label></div></div>
            <div class="row"><div class="col-sm-6 form-group"><label>von</label><input type="date" class="form-control" name="von" value="${jahr}-01-01"></div>
                <div class="col-sm-6 form-group"><label>bis</label><input type="date" class="form-control" name="bis" value="${jahr}-12-31"></div></div>
            <div class="form-group bt-bezug"><label>Zeitraum bezogen auf</label>
                <div><label class="radio-inline"><input type="radio" name="bezug" value="antrag" checked> Antrag</label>
                <label class="radio-inline"><input type="radio" name="bezug" value="festsetzung"> Festsetzung</label>
                <label class="radio-inline"><input type="radio" name="bezug" value="zahlung"> Zahlungseingang</label></div></div>
            <p class="small text-muted">CSV mit Semikolon und Dezimalkomma (öffnet direkt in Excel/LibreOffice). Konten für die Buchungsliste
                in <code>data/config.php</code>: <code>'betreuungBuchhaltung' => ['kontoBank' => '1200', 'kontoErloese' => '8100']</code>.</p>`

        setup() {
            Datum.einrichten(this);
            this.headerText = 'Export für die Buchhaltung';
            this.buttonList = [{name: 'laden', label: 'Herunterladen', style: 'primary'}, {name: 'cancel', label: 'Abbrechen'}];
        }

        afterRender() {
            this.$el.find('[name="art"]').on('change', () =>
                this.$el.find('.bt-bezug').toggle(this.$el.find('[name="art"]:checked').val() === 'uebersicht'));
        }

        actionLaden() {
            const w = n => this.$el.find(`[name="${n}"]${['art', 'bezug'].includes(n) ? ':checked' : ''}`).val();

            if (!w('von') || !w('bis') || w('von') > w('bis')) {
                Espo.Ui.warning('Bitte einen gültigen Zeitraum wählen.');

                return;
            }

            window.location.href = '?entryPoint=betreuungBuchhaltung&' + $.param({art: w('art'), von: w('von'), bis: w('bis'), bezug: w('bezug')});
            this.close();
        }
    };
});
