/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Dashlet „Fristen-Cockpit“ (Plan 5): Montagmorgen auf einen Blick – überfällige Aufgaben, Fälliges der nächsten
 * 14 Tage, je aktiver Person die nächste Berichtsfrist (auch „keine Frist“) und Personen ohne persönlichen Kontakt.
 * Umfang Meine/Team/Alle oben umschaltbar (Vorgabe aus den Dashlet-Optionen).
 */
define('betreuung:views/dashlets/cockpit', ['views/dashlets/abstract/base'], function (Base) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const MAX = 8;
    const TAGE = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    /** „Mi 10.09.“ im laufenden Jahr, sonst „10.09.2025“ – überfällige Fristen liegen oft im Vorjahr */
    const datum = (d, heute) => {
        const [j, m, t] = d.split('-');

        return j === heute.slice(0, 4) ? `${TAGE[new Date(+j, m - 1, +t).getDay()]} ${t}.${m}.` : `${t}.${m}.${j}`;
    };
    const STATUS = {
        ueberfaellig: ['überfällig', 'danger'],
        keine: ['keine Frist', 'warning'],
        bald: ['bald', 'primary'],
        geplant: ['geplant', 'default'],
    };

    return class extends Base {

        name = 'BetreuungCockpit'

        templateContent = `
            <style>
                .bt-ck-kopf { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
                .bt-ck-raster { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
                @media (max-width: 1200px) { .bt-ck-raster { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
                @media (max-width: 600px) { .bt-ck-raster { grid-template-columns: 1fr; } }
                .bt-ck-spalte h5 { margin: 0 0 6px; font-weight: 600; display: flex; justify-content: space-between; }
                .bt-ck-spalte ul { list-style: none; padding: 0; margin: 0; }
                .bt-ck-spalte li { padding: 5px 0; border-top: 1px solid var(--default-border-color); line-height: 1.3; }
                .bt-ck-spalte li:first-child { border-top: 0; }
                .bt-ck-spalte .bt-ck-zeit { white-space: nowrap; }
                .bt-ck-rot { color: var(--state-danger-text); }
                .bt-ck-leer { color: var(--text-muted-color); padding: 5px 0; }
            </style>
            <div class="bt-ck">
                <div class="bt-ck-kopf">
                    <div class="btn-group btn-group-sm bt-segment" role="group" aria-label="Umfang">
                        <button type="button" class="btn btn-default" data-umfang="mein">Meine</button>
                        <button type="button" class="btn btn-default" data-umfang="team">Team</button>
                        <button type="button" class="btn btn-default" data-umfang="alle">Alle</button>
                    </div>
                    <span class="text-muted small bt-ck-stand"></span>
                </div>
                <div class="bt-ck-raster"><span class="text-muted">Lade …</span></div>
            </div>`

        setup() {
            super.setup();
            this.umfang = this.getOption('umfang') || 'mein';
        }

        afterRender() {
            this.$el.find('[data-umfang]').on('click', e => {
                this.umfang = e.currentTarget.dataset.umfang;
                this.actionRefresh();
            });
            this.actionRefresh();
        }

        actionRefresh() {
            this.$el.find('[data-umfang]').removeClass('active').filter(`[data-umfang="${this.umfang}"]`).addClass('active');
            Espo.Ajax.getRequest('Betreuung/cockpit', {umfang: this.umfang}).then(d => this.zeige(d));
        }

        zeige(d) {
            const person = z => z.personId ? `<a href="#Betreuter/view/${esc(z.personId)}">${esc(z.person)}</a>` : '';
            const aufgabe = z => `<a href="#Task/view/${esc(z.id)}">${esc(z.name)}</a>`;
            const spalte = (titel, liste, zeile, leer, rot) => `<div class="bt-ck-spalte">
                <h5><span>${titel}</span><span class="${rot && liste.length ? 'bt-ck-rot' : 'text-muted'}">${liste.length}</span></h5>
                ${liste.length ? `<ul>${liste.slice(0, MAX).map(z => `<li>${zeile(z)}</li>`).join('')}</ul>
                    ${liste.length > MAX ? `<div class="text-muted small">und ${liste.length - MAX} weitere</div>` : ''}`
                    : `<div class="bt-ck-leer">${leer}</div>`}</div>`;

            this.$el.find('.bt-ck-stand').text('Stand ' + d.heute.split('-').reverse().join('.'));
            this.$el.find('.bt-ck-raster').html([
                spalte('Überfällig', d.ueberfaellig,
                    z => `${aufgabe(z)}<br><span class="small"><span class="bt-ck-rot bt-ck-zeit">${datum(z.faellig, d.heute)}</span> ${person(z)}</span>`,
                    'Nichts überfällig.', true),
                spalte('Nächste 14 Tage', d.bald,
                    z => `${aufgabe(z)}<br><span class="small"><span class="bt-ck-zeit">${datum(z.faellig, d.heute)}</span> ${person(z)}</span>`,
                    'In den nächsten 14 Tagen ist nichts fällig.'),
                spalte('Berichte', d.berichte,
                    z => `${person(z)} <span class="label label-${STATUS[z.status][1]}">${STATUS[z.status][0]}</span><br><span class="small">${z.aufgabeId
                        ? `<a href="#Task/view/${esc(z.aufgabeId)}">${esc(z.fristart || z.aufgabe)}</a> ${datum(z.frist, d.heute)}`
                        : '<span class="text-muted">keine offene Berichtsfrist</span>'}</span>`,
                    'Keine aktiven Akten.', d.berichte.some(z => z.status === 'ueberfaellig' || z.status === 'keine')),
                spalte(`Ohne Kontakt (${d.kontaktMonate} Monate)`, d.ohneKontakt,
                    z => `${person(z)}<br><span class="small ${z.tage === null ? 'bt-ck-rot' : 'text-muted'}">${z.tage === null
                        ? 'noch kein Kontakt erfasst' : `seit ${z.tage} Tagen`}</span>`,
                    'Mit allen Personen gab es zuletzt Kontakt.', true),
            ].join(''));
        }
    };
});
