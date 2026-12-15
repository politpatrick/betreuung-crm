/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panels des Fristen-Cockpits (Plan 5): je ein Dashlet für Überfällig, Nächste 14 Tage, Termine, Berichte, Ohne Kontakt
 * und E-Mails – flach, eine Zeile je Eintrag, so viele wie ins Panel passen (höchstens fünf), die Anzahl im Kopf. Welches Panel, ergibt sich aus dem
 * Namen des Dashlets; der Umfang (Meine/Team/Alle) steht in den Dashlet-Optionen. Im Kopf Symbol und Farbe des
 * Bereichs (metadata dashlets.<Name>.bereich → clientDefs), wie überall im Farbschema.
 */
define('betreuung:views/dashlets/cockpit-teil', ['views/dashlets/abstract/base', 'betreuung:symbol'], function (Base, Symbol) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const MAX = 5;
    const TAGE = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    const TEIL = {
        BetreuungUeberfaellig: 'ueberfaellig', BetreuungBald: 'bald', BetreuungTermine: 'termine',
        BetreuungBerichte: 'berichte', BetreuungOhneKontakt: 'ohneKontakt', BetreuungEmails: 'emails',
    };
    /** „Mi 10.09.“ im laufenden Jahr, sonst „10.09.2025“ */
    const datum = (d, heute) => {
        const [j, m, t] = d.slice(0, 10).split('-');

        return j === heute.slice(0, 4) ? `${TAGE[new Date(+j, m - 1, +t).getDay()]} ${t}.${m}.` : `${t}.${m}.${j}`;
    };
    const wann = (z, heute) => {
        const tag = z.beginn.slice(0, 10);
        const morgen = new Date(heute + 'T12:00:00');

        morgen.setDate(morgen.getDate() + 1);
        const t = tag === heute ? 'heute' : tag === morgen.toLocaleDateString('sv-SE') ? 'morgen' : datum(tag, heute);

        return z.ganztags ? t : `${t} ${z.beginn.slice(11, 16)}`;
    };
    const mailZeit = (d, heute) => {
        const z = new Date(d.replace(' ', 'T') + 'Z');

        return z.toLocaleDateString('sv-SE') === heute ? z.toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'})
            : datum(z.toLocaleDateString('sv-SE'), heute);
    };
    const STATUS = {ueberfaellig: ['überfällig', 'danger'], keine: ['keine Frist', 'warning'], bald: ['bald', 'primary'], geplant: ['geplant', 'default']};

    return class extends Base {

        templateContent = `
            <style>
                .bt-pn ul { list-style: none; padding: 0; margin: 0; }
                .bt-pn li { display: flex; align-items: baseline; gap: 8px; padding: 3px 0; border-top: 1px solid var(--default-border-color);
                    line-height: 1.35; min-width: 0; }
                .bt-pn li:first-child { border-top: 0; }
                .bt-pn .bt-pn-text { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                .bt-pn .bt-pn-rechts { flex: none; white-space: nowrap; font-size: var(--12px); color: var(--text-muted-color); }
                .bt-pn .bt-pn-rot { color: var(--state-danger-text); }
                .bt-pn .bt-pn-leer { color: var(--text-muted-color); padding: 3px 0; }
                .bt-pn .bt-pn-fuss { display: flex; justify-content: space-between; font-size: var(--12px); padding-top: 2px; }
                .bt-pn-zahl { margin-left: 6px; font-weight: 600; }
                .bt-pn-symbol { margin-right: 6px; }
                .bt-pn-zahl.bt-pn-rot { color: var(--state-danger-text); }
            </style>
            <div class="bt-pn"><span class="text-muted">Lade …</span></div>`

        setup() {
            super.setup();
            this.teil = TEIL[this.name] || TEIL[this.options.name] || 'ueberfaellig';
        }

        afterRender() {
            this.$el.on('click', '[data-mails-zuordnen]', () =>
                this.createView('emailOffen', 'betreuung:views/modals/email-offen', {}, v => v.render()));
            this.actionRefresh();
        }

        actionRefresh() {
            Espo.Ajax.getRequest('Betreuung/cockpit', {umfang: this.getOption('umfang') || 'mein', teil: this.teil}).then(d => this.zeige(d));
        }

        /** Symbol des Bereichs und Anzahl im Kopf des Panels, Anzahl rot wenn Handlungsbedarf */
        zahl(n, rot) {
            const $titel = this.$el.closest('.dashlet, .panel').find('.panel-title').first();
            const bereich = this.getMetadata().get(['dashlets', this.name || this.options.name, 'bereich']);

            if (bereich && !$titel.find('.bt-pn-symbol').length) {
                $titel.prepend($('<span class="bt-pn-symbol">').html(Symbol.html(this, bereich)));
            }

            $titel.find('.bt-pn-zahl').remove();
            $titel.append($('<span class="bt-pn-zahl">').text(n).addClass(rot && n ? 'bt-pn-rot' : 'text-muted'));
        }

        zeige(d) {
            const h = d.heute;
            const person = z => z.personId ? `<a href="#Betreuter/view/${esc(z.personId)}">${esc(z.person)}</a>` : '';
            const zeile = (text, rechts, rot) => `<li><span class="bt-pn-text">${text}</span>
                <span class="bt-pn-rechts${rot ? ' bt-pn-rot' : ''}">${rechts}</span></li>`;
            const liste = (eintraege, form, leer, mehr, zahl) => {
                const n = zahl ?? eintraege.length;

                return eintraege.length
                    ? `<ul>${eintraege.slice(0, MAX).map(form).join('')}</ul><div class="bt-pn-fuss bt-pn-mehr${n > MAX ? '' : ' hidden'}"><span></span>
                        <a href="${mehr}">alle ${n}</a></div>`
                    : `<div class="bt-pn-leer">${leer}</div>`;
            };
            const aufgabe = z => `<a href="#Task/view/${esc(z.id)}" title="${esc(z.name)}">${esc(z.name)}</a>`;
            let html;

            switch (this.teil) {
                case 'ueberfaellig':
                case 'bald': {
                    const l = d[this.teil];
                    const rot = this.teil === 'ueberfaellig';

                    this.zahl(l.length, rot);
                    // Person nur, wenn sie nicht schon im Namen der Aufgabe steht („Jahresbericht – Erika Beispiel“)
                    html = liste(l, z => zeile(`${aufgabe(z)}${z.person && !z.name.includes(z.person) ? ' <span class="text-muted">·</span> ' + person(z) : ''}`,
                        datum(z.faellig, h), rot),
                        rot ? 'Nichts überfällig.' : 'In den nächsten 14 Tagen ist nichts fällig.', '#Task');
                    break;
                }
                case 'termine':
                    this.zahl(d.termine.length);
                    html = liste(d.termine, z => zeile(`<a href="#Meeting/view/${esc(z.id)}" title="${esc(z.name)}">${esc(z.name)}</a>${z.person
                        ? ' <span class="text-muted">·</span> ' + person(z) : ''}${z.ort ? ` <span class="text-muted">· ${esc(z.ort)}</span>` : ''}`, wann(z, h)),
                        'Keine Termine in den nächsten 7 Tagen.', '#Calendar');
                    break;
                case 'berichte':
                    this.zahl(d.berichte.length, d.berichte.some(z => z.status === 'ueberfaellig' || z.status === 'keine'));
                    html = liste(d.berichte, z => zeile(`${person(z)} <span class="label label-${STATUS[z.status][1]}">${STATUS[z.status][0]}</span>${z.aufgabeId
                        ? ` <a class="text-muted" href="#Task/view/${esc(z.aufgabeId)}">${esc(z.fristart || z.aufgabe)}</a>` : ''}`,
                        z.frist ? datum(z.frist, h) : '–', z.status === 'ueberfaellig'), 'Keine aktiven Akten.', '#Betreuter');
                    break;
                case 'ohneKontakt':
                    this.zahl(d.ohneKontakt.length, true);
                    html = liste(d.ohneKontakt, z => zeile(person(z), z.tage === null ? 'noch nie' : `seit ${z.tage} Tagen`, z.tage === null),
                        `Mit allen Personen gab es in den letzten ${d.kontaktMonate} Monaten Kontakt.`, '#Betreuter');
                    break;
                case 'emails': {
                    const m = d.emails;

                    this.zahl(m.ungelesen);
                    html = liste(m.liste, z => zeile(`<a href="#Email/view/${esc(z.id)}" title="${esc(z.betreff)}">${esc(z.betreff || '(ohne Betreff)')}</a>
                        <span class="text-muted">· ${esc(z.von)}</span>`, mailZeit(z.datum, h)), 'Keine ungelesenen E-Mails.', '#Email', m.ungelesen)
                        + (m.ohneAkte ? `<div class="bt-pn-fuss"><a role="button" data-mails-zuordnen><span class="fas fa-folder-open"></span>
                            ${m.ohneAkte} ohne Akte zuordnen</a></div>` : '');
                    break;
                }
            }

            this.$el.find('.bt-pn').html(html);
            this.einpassen();
        }

        /** Nur so viele Einträge, wie ins Panel passen; dann „alle N“ zeigen */
        einpassen() {
            // Antwort kam erst nach dem Verlassen der Startseite: die Kachel ist schon entfernt
            if (!this.el) {
                return;
            }

            const koerper = this.$el.closest('.dashlet-body').get(0) || this.el.parentElement;
            const $li = this.$el.find('.bt-pn li');

            if (!koerper) {
                return;
            }

            for (let i = $li.length - 1; i > 0 && koerper.scrollHeight > koerper.clientHeight + 1; i--) {
                $li.eq(i).remove();
                this.$el.find('.bt-pn-mehr').removeClass('hidden');
            }
        }
    };
});
