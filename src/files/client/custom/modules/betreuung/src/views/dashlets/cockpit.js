/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Dashlet „Fristen-Cockpit“ (Plan 5): die Startseite auf einen Blick, ohne Scrollen – überfällige Aufgaben, Fälliges der
 * nächsten 14 Tage, Termine von heute bis in 7 Tagen, je aktiver Person die nächste Berichtsfrist (auch „keine Frist“),
 * Personen ohne persönlichen Kontakt und der Stand der E-Mails. Je Kachel höchstens fünf Einträge, der Rest über
 * „und N weitere“. Umfang Meine/Team/Alle oben umschaltbar (Vorgabe aus den Dashlet-Optionen).
 */
define('betreuung:views/dashlets/cockpit', ['views/dashlets/abstract/base'], function (Base) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const MAX = 5;
    const TAGE = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    /** „Mi 10.09.“ im laufenden Jahr, sonst „10.09.2025“ – überfällige Fristen liegen oft im Vorjahr */
    const datum = (d, heute) => {
        const [j, m, t] = d.slice(0, 10).split('-');

        return j === heute.slice(0, 4) ? `${TAGE[new Date(+j, m - 1, +t).getDay()]} ${t}.${m}.` : `${t}.${m}.${j}`;
    };
    /** Termin: „heute 09:00“, „morgen 14:30“, sonst „Di 15.12. 09:00“ */
    const wann = (z, heute) => {
        const tag = z.beginn.slice(0, 10);
        const morgen = new Date(heute + 'T12:00:00');

        morgen.setDate(morgen.getDate() + 1);
        const t = tag === heute ? 'heute' : tag === morgen.toLocaleDateString('sv-SE') ? 'morgen' : datum(tag, heute);

        return z.ganztags ? t : `${t} ${z.beginn.slice(11, 16)}`;
    };
    /** Uhrzeit einer Mail (UTC aus der Datenbank) in Ortszeit, heute nur die Uhrzeit */
    const mailZeit = (d, heute) => {
        const z = new Date(d.replace(' ', 'T') + 'Z');

        return z.toLocaleDateString('sv-SE') === heute ? z.toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'})
            : datum(z.toLocaleDateString('sv-SE'), heute);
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
                .bt-ck-kopf { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
                .bt-ck-raster { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px 18px; }
                @media (max-width: 1100px) { .bt-ck-raster { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
                @media (max-width: 600px) { .bt-ck-raster { grid-template-columns: 1fr; } }
                .bt-ck-spalte h5 { margin: 0 0 4px; font-weight: 600; display: flex; justify-content: space-between; }
                .bt-ck-spalte ul { list-style: none; padding: 0; margin: 0; }
                .bt-ck-spalte li { padding: 4px 0; border-top: 1px solid var(--default-border-color); line-height: 1.3;
                    overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                .bt-ck-spalte li:first-child { border-top: 0; }
                .bt-ck-spalte .bt-ck-zeit { white-space: nowrap; }
                .bt-ck-rot { color: var(--state-danger-text); }
                .bt-ck-leer { color: var(--text-muted-color); padding: 4px 0; }
                .bt-ck-mehr { font-size: var(--12px); }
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
            this.$el.on('click', '[data-mails-zuordnen]', () =>
                this.createView('emailOffen', 'betreuung:views/modals/email-offen', {}, v => v.render()));
            this.actionRefresh();
        }

        actionRefresh() {
            this.$el.find('[data-umfang]').removeClass('active').filter(`[data-umfang="${this.umfang}"]`).addClass('active');
            Espo.Ajax.getRequest('Betreuung/cockpit', {umfang: this.umfang}).then(d => this.zeige(d));
        }

        zeige(d) {
            const h = d.heute;
            const person = z => z.personId ? `<a href="#Betreuter/view/${esc(z.personId)}">${esc(z.person)}</a>` : '';
            const aufgabe = z => `<a href="#Task/view/${esc(z.id)}" title="${esc(z.name)}">${esc(z.name)}</a>`;
            const spalte = (titel, liste, zeile, o) => `<div class="bt-ck-spalte">
                <h5><span>${titel}</span><span class="${o.rot ? 'bt-ck-rot' : 'text-muted'}">${o.zahl ?? liste.length}</span></h5>
                ${o.vorspann || ''}
                ${liste.length ? `<ul>${liste.slice(0, MAX).map(z => `<li>${zeile(z)}</li>`).join('')}</ul>
                    ${(o.zahl ?? liste.length) > MAX ? `<a class="bt-ck-mehr" href="${o.mehr}">und ${(o.zahl ?? liste.length) - MAX} weitere</a>` : ''}`
                    : `<div class="bt-ck-leer">${o.leer}</div>`}</div>`;
            const m = d.emails;

            this.$el.find('.bt-ck-stand').text('Stand ' + h.split('-').reverse().join('.'));
            this.$el.find('.bt-ck-raster').html([
                spalte('Überfällig', d.ueberfaellig,
                    z => `${aufgabe(z)}<br><span class="small"><span class="bt-ck-rot bt-ck-zeit">${datum(z.faellig, h)}</span> ${person(z)}</span>`,
                    {leer: 'Nichts überfällig.', rot: d.ueberfaellig.length > 0, mehr: '#Task'}),
                spalte('Nächste 14 Tage', d.bald,
                    z => `${aufgabe(z)}<br><span class="small"><span class="bt-ck-zeit">${datum(z.faellig, h)}</span> ${person(z)}</span>`,
                    {leer: 'In den nächsten 14 Tagen ist nichts fällig.', mehr: '#Task'}),
                spalte('Termine (7 Tage)', d.termine,
                    z => `<a href="#Meeting/view/${esc(z.id)}" title="${esc(z.name)}">${esc(z.name)}</a><br><span class="small">
                        <span class="bt-ck-zeit">${wann(z, h)}</span> ${person(z)}${z.ort ? ` <span class="text-muted">· ${esc(z.ort)}</span>` : ''}</span>`,
                    {leer: 'Keine Termine in den nächsten 7 Tagen.', mehr: '#Calendar'}),
                spalte('Berichte', d.berichte,
                    z => `${person(z)} <span class="label label-${STATUS[z.status][1]}">${STATUS[z.status][0]}</span><br><span class="small">${z.aufgabeId
                        ? `<a href="#Task/view/${esc(z.aufgabeId)}">${esc(z.fristart || z.aufgabe)}</a> ${datum(z.frist, h)}`
                        : '<span class="text-muted">keine offene Berichtsfrist</span>'}</span>`,
                    {leer: 'Keine aktiven Akten.', rot: d.berichte.some(z => z.status === 'ueberfaellig' || z.status === 'keine'), mehr: '#Betreuter'}),
                spalte(`Ohne Kontakt (${d.kontaktMonate} Monate)`, d.ohneKontakt,
                    z => `${person(z)}<br><span class="small ${z.tage === null ? 'bt-ck-rot' : 'text-muted'}">${z.tage === null
                        ? 'noch kein Kontakt erfasst' : `seit ${z.tage} Tagen`}</span>`,
                    {leer: 'Mit allen Personen gab es zuletzt Kontakt.', rot: d.ohneKontakt.length > 0, mehr: '#Betreuter'}),
                spalte('E-Mails ungelesen', m.liste,
                    z => `<a href="#Email/view/${esc(z.id)}" title="${esc(z.betreff)}">${esc(z.betreff || '(ohne Betreff)')}</a><br><span class="small">
                        <span class="bt-ck-zeit">${mailZeit(z.datum, h)}</span> <span class="text-muted">${esc(z.von)}</span>${z.personId ? ' · ' + person(z) : ''}</span>`,
                    {zahl: m.ungelesen, leer: 'Keine ungelesenen E-Mails.', mehr: '#Email',
                        vorspann: m.ohneAkte ? `<div class="small" style="margin-bottom: 4px"><a role="button" data-mails-zuordnen>
                            <span class="fas fa-folder-open"></span> ${m.ohneAkte} eingegangene ohne Akte zuordnen</a></div>` : ''}),
            ].join(''));
        }
    };
});
