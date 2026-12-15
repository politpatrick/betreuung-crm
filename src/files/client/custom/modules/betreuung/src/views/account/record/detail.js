/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Detailansicht der Institution: Panels in der persönlichen Anordnung des Benutzers, Reiter über der ganzen
 * Seite (clientDefs.betreuungReiter, betreuung:reiter-leiste).
 */
define('betreuung:views/account/record/detail', ['views/record/detail', 'betreuung:reiter-leiste'],
    function (DetailRecordView, ReiterLeiste) {

    return class extends DetailRecordView {

        bottomView = 'betreuung:views/record/detail-bottom-persoenlich'
        sideView = 'betreuung:views/record/detail-side-persoenlich'

        afterRender() {
            super.afterRender();
            ReiterLeiste.einrichten(this);
        }

        onInvalid(felder) {
            super.onInvalid(felder);
            this.btReiterUngueltig && this.btReiterUngueltig(felder);
        }
    };
});
