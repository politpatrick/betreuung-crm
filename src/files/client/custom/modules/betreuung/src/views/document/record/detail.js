/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Detailseite des Dokuments (Wunsch des Nutzers, 14.12.2026): links (2/3) das Dokument selbst (PDF aus paperless bzw.
 * PDF-Anhang, sonst ein Hinweis), so lang wie die rechte Spalte; rechts (1/3) untereinander die Felder (Name, betreute
 * Person …), Institutionen und Zuständig.
 * Die Panels von EspoCRM bleiben dieselben Ansichten; nach dem Zeichnen wandern Feld- und untere Panels nur in die
 * rechte Spalte. Auf dem Handy stehen die Felder oben, statt des eingebetteten PDF ein Link (iOS zeigt in eingebetteten
 * PDFs nur die erste Seite).
 */
define('betreuung:views/document/record/detail', ['views/record/detail', 'betreuung:dokument-vorschau'],
function (DetailRecordView, Vorschau) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends DetailRecordView {

        setup() {
            super.setup();

            this.listenTo(this.model, 'change:paperlessId change:fileId', () => {
                if (this.isRendered()) {
                    this.vorschauZeigen();
                }
            });
        }

        afterRender() {
            super.afterRender();

            const $grid = this.$el.find('.record-grid').first();

            $grid.addClass('bt-dokument');
            $grid.children('.side').prepend($grid.find('> .left > .middle'), $grid.find('> .left > .bottom'));

            if (!$grid.find('> .left > .bt-dokument-vorschau').length) {
                $grid.children('.left').prepend('<div class="panel panel-default bt-dokument-vorschau"></div>');
            }

            this.vorschauZeigen();
        }

        vorschauZeigen() {
            const $box = this.$el.find('.bt-dokument-vorschau');
            const q = Vorschau.quelle(this.model.attributes);

            $box.toggleClass('bt-mit-pdf', q.art === 'pdf');

            if (q.art === 'hinweis') {
                $box.html(`<div class="panel-body bt-dokument-hinweis text-muted">${esc(q.text)}</div>`);

                return;
            }

            // Gleiche Quelle nicht neu laden (jede Feldänderung zeichnet sonst das PDF neu)
            if ($box.find('iframe').attr('src') === q.url) {
                return;
            }

            const titel = esc(this.model.get('name') || 'Dokument');

            $box.html(`<iframe src="${q.url}" title="${titel}"></iframe>
                <div class="panel-body bt-dokument-link"><a href="${q.url}" target="_blank" rel="noopener">
                    <span class="fas fa-file-pdf"></span> ${titel} öffnen</a></div>`);
        }
    };
});
