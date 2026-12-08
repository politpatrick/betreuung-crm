/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Akutcheck am Termin „Erstgespräch“: je besprochenem Thema Handlungsbedarf ja/nein und nächster Schritt (nur Anzeige).
 */
define('betreuung:views/meeting/fields/akutcheck', ['views/fields/base'], function (Dep) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends Dep {

        detailTemplateContent = `{{{tabelle}}}`
        listTemplateContent = `{{{tabelle}}}`
        editTemplateContent = `{{{tabelle}}}`

        data() {
            const liste = this.model.get(this.name) || [];

            return {...super.data(), tabelle: liste.length ? `<table class="table table-condensed" style="margin: 0"><tbody>
                ${liste.map(a => `<tr><td>${esc(a.thema)}</td><td>${a.bedarf ? '<span class="text-danger">Bedarf</span>' : 'kein Bedarf'}</td>
                    <td>${esc(a.schritt || '')}${a.frist ? ` (bis ${esc(a.frist.split('-').reverse().join('.'))})` : ''}</td></tr>`).join('')}
                </tbody></table>` : '<span class="none-value">–</span>'};
        }

        fetch() {
            return {};
        }
    };
});
