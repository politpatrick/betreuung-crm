/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Administration → Eingangswege (Fax, eBO) (Plan 30): Absenderregeln, an denen abgerufene Mails als Fax bzw. eBO erkannt
 * werden.
 */
define('betreuung:views/admin/eingangswege', ['views/settings/record/edit'], function (Edit) {

    return class extends Edit {

        layoutName = 'betreuungEingangswege'

        saveAndContinueEditingAction = false
    };
});
