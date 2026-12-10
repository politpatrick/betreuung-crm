/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Ort eines Termins: in der Detailansicht Links zu Google Maps und Apple Karten.
 */
define('betreuung:views/meeting/fields/ort', ['views/fields/varchar', 'betreuung:karten'], function (Feld, Karten) {

    return class extends Feld {

        afterRender() {
            super.afterRender();

            if (this.mode === this.MODE_DETAIL) {
                this.$el.find('.bt-karten').remove();
                this.$el.append(Karten.html(this.model.get(this.name)));
            }
        }
    };
});
