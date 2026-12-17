/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Detailansicht der Genehmigung: Hinweis oben, wenn bei der Person der Aufgabenbereich fehlt, den die Genehmigung
 * voraussetzt (betreuung:aufgabenbereich-pruefung) – nur Hinweis, kein Hindernis: der Beschluss kann neuer sein als die
 * Angaben in der Akte.
 */
define('betreuung:views/genehmigung/record/detail', ['views/record/detail', 'betreuung:aufgabenbereich-pruefung'],
    function (DetailRecordView, Pruefung) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends DetailRecordView {

        setup() {
            super.setup();
            this.listenTo(this.model, 'sync change:art change:betreuterId', () => this.isRendered() && this.hinweisZeigen());
        }

        afterRender() {
            super.afterRender();
            this.hinweisZeigen();
        }

        hinweisZeigen() {
            const id = this.model.get('betreuterId');

            if (!id) {
                this.$el.find('.bt-aufgabenbereich-hinweis').remove();

                return;
            }

            Espo.Ajax.getRequest(`Betreuter/${id}`, {select: 'aufgabenkreise'}).then(p => {
                const fehlt = Pruefung.fehlt(this.model.get('art'), p.aufgabenkreise);

                this.$el.find('.bt-aufgabenbereich-hinweis').remove();

                if (!fehlt || !this.isRendered()) {
                    return;
                }

                this.$el.find('.record-grid').first().before(`<div class="alert alert-warning bt-aufgabenbereich-hinweis" role="status">
                    <span class="fas fa-exclamation-triangle" aria-hidden="true"></span>
                    Bei ${esc(this.model.get('betreuterName'))} ist der Aufgabenbereich „${esc(this.getLanguage().translateOption(fehlt, 'aufgabenkreise', 'Betreuter'))}“
                    nicht eingetragen. Diese Genehmigung setzt ihn voraus – bitte den Beschluss prüfen und an der Person nachtragen.</div>`);
            }).catch(() => {});
        }
    };
});
