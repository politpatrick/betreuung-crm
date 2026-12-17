/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Zeile der Themenkarte für ein eigenes Feld: Auswahl aus den Zeilen der gewählten Themenkarte
 * (metadata app.betreuungStammblatt), folgt der Themenkarte.
 */
define('betreuung:views/feld/fields/merkmal', ['views/fields/enum'], function (EnumView) {

    return class extends EnumView {

        setup() {
            super.setup();
            this.listenTo(this.model, 'change:bereich', () => {
                this.setupOptions();
                this.model.get('merkmal') && !this.params.options.includes(this.model.get('merkmal')) && this.model.set('merkmal', '');
                this.isRendered() && this.reRender();
            });
        }

        setupOptions() {
            const bereiche = this.getMetadata().get(['app', 'betreuungStammblatt', 'bereiche']) || [];
            const b = bereiche.find(x => x.name === this.model.get('bereich'));

            this.params.options = ['', ...(b ? b.merkmale : [])];
            this.translatedOptions = Object.fromEntries(this.params.options.map(o => [o, o || '– Zeile wählen –']));
        }
    };
});
