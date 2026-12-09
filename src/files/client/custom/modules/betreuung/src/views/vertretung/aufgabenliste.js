/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Tabelle offener Aufgaben einer Vertretung (Panel und Dashlet „Vertretung“).
 */
define('betreuung:views/vertretung/aufgabenliste', [], function () {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';

    return {
        html(liste) {
            if (!liste.length) {
                return '<span class="text-muted">Keine offenen Aufgaben bis zum Ende der Vertretung.</span>';
            }

            const heute = new Date().toLocaleDateString('sv-SE');

            return `<table class="table table-condensed" style="margin-bottom: 0"><tbody>${liste.map(a => `<tr>
                <td style="white-space: nowrap" class="${a.faellig && a.faellig < heute ? 'text-danger' : ''}">${datum(a.faellig)}</td>
                <td><a href="#Task/view/${esc(a.id)}">${esc(a.name)}</a>${a.fristart ? ` <span class="text-muted small">${esc(a.fristart)}</span>` : ''}</td>
                <td>${a.personId ? `<a href="#Betreuter/view/${esc(a.personId)}">${esc(a.person)}</a>` : ''}</td></tr>`).join('')}</tbody></table>`;
        },
    };
});
