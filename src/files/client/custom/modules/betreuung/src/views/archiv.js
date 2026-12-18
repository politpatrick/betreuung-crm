/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Archiv (Wunsch des Nutzers, 18.12.2026; ADR 0024): Ersatz für die Oberfläche von paperless bei der täglichen Arbeit.
 * Liste: Suche (Suchmaschine und Suchsyntax von paperless) und Filter, darunter die Treffer als Tabelle über die volle
 * Breite, seitenweise (50 je Seite, auch bei Tausenden Dokumenten). Detail (#BetreuungArchiv/index/id=…): Vorschau,
 * Angaben bearbeiten, Fassungen ansehen und herunterladen, Vor/Zurück durch die Treffer, zurück zur Liste mit
 * derselben Suche. Gesucht und gespeichert wird über Betreuung/archiv (Tools/Archiv), mit den Rechten des CRM.
 * Teil 2: Hochladen (mit Person, dann wie jeder Eingang im Posteingang), Notizen, Verlauf, Vorschläge von paperless
 * für Typ, Tags und Datum, Wortvorschläge beim Tippen (nur Administratoren) und gemerkte Suchen („Ansichten“, je
 * Nutzer in den Einstellungen: betreuungArchivAnsichten).
 * Einrichtung (Tags verwalten, Arbeitsabläufe, E-Mail-Abruf …) bleibt in paperless („Verwaltung in paperless“, nur
 * für Administratoren).
 */
define('betreuung:views/archiv', ['view', 'betreuung:views/posteingang/hilfen', 'betreuung:suchauswahl', 'betreuung:datum-eingabe',
    'betreuung:seitenkopf', 'betreuung:editor'], function (View, Hilfen, Suche, Datum, Seitenkopf, Editor) {

    const {esc, fmtDate} = Hilfen;
    const SORTIERUNG = [['datum', 'Datum, neueste zuerst'], ['datumAlt', 'Datum, älteste zuerst'], ['titel', 'Titel'],
        ['korrespondent', 'Korrespondent'], ['hinzugefuegt', 'Zuletzt hinzugefügt']];
    const SCHLUESSEL = 'betreuungArchivSuche';
    const HOECHSTENS = 30 * 1024 * 1024;
    // Zeitpunkt aus paperless (ISO mit Zone) in Ortszeit
    const ortszeit = s => s ? new Date(s).toLocaleString('de-DE', {dateStyle: 'medium', timeStyle: 'short'}) : '';
    const zeit = s => s ? `${fmtDate(s.slice(0, 10))}${s.length > 10 ? ' ' + s.slice(11, 16) : ''}` : '';

    return class extends View {

        templateContent = `
            {{{kopf}}}
            <form class="bt-ar-suche" role="search" autocomplete="off">
                <div class="input-group">
                    <input type="search" class="form-control" name="q" aria-label="Suche im Archiv" list="bt-ar-woerter"
                        placeholder="Suchen – Wörter, „genaue Wendung“, AND/OR/NOT, tag:…, korrespondent:…">
                    <span class="input-group-btn"><button type="submit" class="btn btn-default" title="Suchen" aria-label="Suchen">
                        <span class="fas fa-search"></span></button></span>
                </div>
                <div class="bt-ar-filter">
                    <span class="bt-ar-f"><select name="person" aria-label="Betreute Person"></select></span>
                    <span class="bt-ar-f"><select name="korrespondent" aria-label="Korrespondent"></select></span>
                    <span class="bt-ar-f"><select name="typ" aria-label="Dokumenttyp"></select></span>
                    <span class="bt-ar-f"><select name="tag" aria-label="Tag hinzufügen"></select></span>
                    <span class="bt-ar-f bt-ar-datum"><input type="date" class="form-control" name="von" aria-label="Datum von"></span>
                    <span class="bt-ar-f bt-ar-datum"><input type="date" class="form-control" name="bis" aria-label="Datum bis"></span>
                    <span class="bt-ar-f"><select name="sortierung" aria-label="Sortierung"></select></span>
                </div>
                <datalist id="bt-ar-woerter"></datalist>
                <div class="bt-ar-chips" aria-label="Gewählte Tags"></div>
                <div class="bt-ar-ansichten" aria-label="Gemerkte Suchen"></div>
            </form>
            <div class="bt-ar-listenansicht">
                <div class="bt-ar-kopf"><span class="bt-ar-anzahl small text-muted" aria-live="polite"></span>
                    <span class="bt-ar-kopf-rechts"><span class="bt-ar-seiten"></span>
                    <button type="button" class="btn btn-default btn-sm" data-hochladen title="Dateien ins Archiv hochladen; sie erscheinen nach der Verarbeitung im Posteingang">
                        <span class="fas fa-upload fa-sm"></span> Hochladen</button>
                    <input type="file" class="hidden" multiple data-dateien aria-label="Dateien wählen"></span></div>
                <form class="panel panel-default bt-ar-hochladen hidden" autocomplete="off"><div class="panel-body">
                    <div class="bt-ar-hoch-dateien small"></div>
                    <div class="bt-ar-hoch-zeile">
                        <span class="bt-ar-f"><select name="hochPerson" aria-label="Betreute Person"></select></span>
                        <button type="submit" class="btn btn-primary">Hochladen</button>
                        <button type="button" class="btn btn-default" data-hoch-abbrechen>Abbrechen</button>
                    </div></div></form>
                <div class="panel panel-default bt-ar-tabelle"><table class="table"><thead><tr>
                    <th>Titel</th><th class="bt-ar-schmal-aus">Person</th><th class="bt-ar-schmal-aus">Korrespondent</th>
                    <th class="bt-ar-schmal-aus">Dokumenttyp</th><th style="width: 7em">Datum</th></tr></thead><tbody></tbody></table></div>
                <div class="bt-ar-kopf"><span></span><span class="bt-ar-seiten"></span></div>
            </div>
            <div class="bt-ar-detailansicht hidden">
                <div class="bt-ar-leiste">
                    <a role="button" class="btn btn-text" data-zur-liste><span class="fas fa-chevron-left fa-sm"></span> Zurück zur Liste</a>
                    <span class="bt-ar-blaettern">
                        <button type="button" class="btn btn-default btn-sm" data-blaettern="-1" title="Vorheriges Dokument der Liste"
                            aria-label="Vorheriges Dokument"><span class="fas fa-chevron-up"></span></button>
                        <button type="button" class="btn btn-default btn-sm" data-blaettern="1" title="Nächstes Dokument der Liste"
                            aria-label="Nächstes Dokument"><span class="fas fa-chevron-down"></span></button>
                    </span>
                </div>
                <div class="bt-ar-arbeit">
                    <div class="bt-ar-vorschau panel panel-default"><iframe title="Vorschau"></iframe></div>
                    <div class="bt-ar-seite">
                        <form class="bt-ar-form panel panel-default" autocomplete="off"><div class="panel-body"></div></form>
                        <div class="panel panel-default bt-ar-fassungen hidden"><div class="panel-heading"><h4 class="panel-title">Fassungen</h4></div>
                            <div class="panel-body"></div></div>
                        <div class="panel panel-default bt-ar-notizen"><div class="panel-heading"><h4 class="panel-title">Notizen</h4></div>
                            <div class="panel-body"><div class="bt-ar-notizliste"></div>
                                <form class="bt-ar-notizform" autocomplete="off">
                                    <textarea class="form-control" name="notiz" rows="2" maxlength="5000" aria-label="Neue Notiz"
                                        placeholder="Notiz hinzufügen …"></textarea>
                                    <button type="submit" class="btn btn-default btn-sm">Notiz speichern</button>
                                </form></div></div>
                        <details class="panel panel-default bt-ar-verlauf"><summary class="panel-heading"><h4 class="panel-title">Verlauf</h4></summary>
                            <div class="panel-body"></div></details>
                    </div>
                </div>
            </div>
            <style>
                .bt-ar-suche { margin-bottom: 12px; }
                .bt-ar-filter { display: flex; flex-wrap: wrap; gap: var(--8px); margin-top: var(--8px); }
                .bt-ar-f { flex: 1 1 11em; min-width: 0; }
                .bt-ar-datum { flex: 0 1 9em; }
                .bt-ar-chips:not(:empty) { margin-top: var(--6px); }
                .bt-chip { display: inline-flex; align-items: center; gap: 4px; margin: 2px 4px 2px 0; padding: 2px 4px 2px 10px;
                    border-radius: 999px; background: var(--bt-segment-track); font-size: var(--13px); }
                .bt-chip button { border: 0; background: none; min-width: var(--24px); min-height: var(--24px); line-height: 1; color: inherit; }
                .bt-ar-kopf { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 4px 0 8px; }
                .bt-ar-seiten { display: inline-flex; align-items: center; gap: 6px; }
                .bt-ar-tabelle { margin: 0; }
                .bt-ar-tabelle table { margin: 0; }
                .bt-ar-tabelle tbody tr { cursor: pointer; }
                .bt-ar-tabelle tbody tr:focus-visible { outline: 2px solid var(--input-border-focus); outline-offset: -2px; }
                .bt-ar-titel { font-weight: 500; overflow-wrap: anywhere; }
                .bt-ar-stelle { font-size: var(--12px); color: var(--text-muted-color); margin-top: 2px; }
                .bt-ar-tags { font-size: var(--12px); color: var(--text-muted-color); }
                .bt-ar-leiste { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
                .bt-ar-blaettern { display: inline-flex; gap: 6px; }
                .bt-ar-arbeit { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 12px; }
                /* Vorschau füllt die Zeile: unten bündig mit der rechten Spalte, mindestens bildschirmhoch */
                .bt-ar-vorschau { margin: 0; display: flex; overflow: hidden; }
                .bt-ar-vorschau iframe { flex: 1; width: 100%; min-height: max(50vh, calc(100vh - 200px)); border: 0; display: block; }
                .bt-ar-seite { display: flex; flex-direction: column; gap: 12px; }
                .bt-ar-seite > .panel { margin: 0; }
                .bt-ar-form .form-group { margin-bottom: 10px; }
                .bt-ar-form label { font-weight: 500; margin-bottom: 3px; }
                .bt-ar-knoepfe { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
                .bt-ar-fassung { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 6px 0;
                    border-top: 1px solid var(--default-border-color); }
                .bt-ar-fassung:first-child { border-top: 0; }
                /* Name darf umbrechen, die Knöpfe bleiben beisammen auf einer Zeile */
                .bt-ar-fassung > div { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
                .bt-ar-fassung > .btn-group { flex: 0 0 auto; display: inline-flex; white-space: nowrap; }
                .bt-ar-fassung.gezeigt .bt-ar-fassung-name { font-weight: 600; }
                .bt-ar-kopf-rechts { display: inline-flex; align-items: center; gap: 12px; }
                .bt-ar-hoch-zeile { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
                .bt-ar-hochladen { margin-bottom: 8px; }
                .bt-ar-ansichten:not(:empty) { margin-top: var(--6px); display: flex; flex-wrap: wrap; align-items: center; gap: 2px 4px; }
                .bt-ar-ansicht .bt-ar-ansicht-name { min-width: 0; padding: 0; font-weight: 500; }
                .bt-ar-vorschlaege { margin-top: 10px; font-size: var(--13px); }
                .bt-ar-vorschlaege .btn { margin: 2px 4px 2px 0; }
                .bt-ar-notiz { padding: 6px 0; border-bottom: 1px solid var(--default-border-color); }
                .bt-ar-notiz-text { white-space: pre-wrap; overflow-wrap: anywhere; }
                .bt-ar-notiz-kopf { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
                .bt-ar-notizform { margin-top: 8px; display: flex; flex-direction: column; align-items: flex-start; gap: 6px; }
                .bt-ar-verlauf > summary { cursor: pointer; list-style: none; }
                .bt-ar-verlauf > summary::-webkit-details-marker { display: none; }
                .bt-ar-verlauf > summary .panel-title::after { content: " ›"; color: var(--text-muted-color); }
                .bt-ar-verlauf[open] > summary .panel-title::after { content: " ⌄"; }
                .bt-ar-eintrag { padding: 5px 0; border-top: 1px solid var(--default-border-color); font-size: var(--13px); }
                .bt-ar-eintrag:first-child { border-top: 0; }
                @media (max-width: 1300px) { .bt-ar-arbeit { grid-template-columns: 1fr; } }
                @media (max-width: 900px) { .bt-ar-schmal-aus { display: none; } }
            </style>`

        data() {
            const admin = this.getUser().isAdmin();

            return {kopf: Seitenkopf.html(this, 'BetreuungArchiv', 'Archiv', {knoepfe: admin ? `<button type="button" class="btn btn-default"
                data-action="paperless" title="Tags, Korrespondenten, Arbeitsabläufe, E-Mail-Abruf und Papierkorb in paperless">
                <span class="fas fa-up-right-from-square fa-sm"></span> Verwaltung in paperless</button>` : ''})};
        }

        setup() {
            Datum.einrichten(this);
            this.gemerkt = this.lesen();
            this.filter = {tags: this.gemerkt.tags ? String(this.gemerkt.tags).split(',').filter(Boolean).map(Number) : []};
            this.seite = +this.gemerkt.seite || 1;
            this.gewaehlt = this.options.id || null;
            this.liste = [];
            this.stamm = null;
            this.suchNr = 0;
            this.ereignisse = {
                'submit .bt-ar-suche': e => { e.preventDefault(); this.seite = 1; this.suchen(); },
                'change .bt-ar-suche select, .bt-ar-suche input[type=date]': e => this.filterGeaendert(e.currentTarget),
                'click .bt-ar-chips button': e => this.tagEntfernen(+e.currentTarget.dataset.tag),
                'click .bt-ar-tabelle tbody tr[data-id]': e => this.oeffnen(+e.currentTarget.dataset.id),
                'keydown .bt-ar-tabelle tbody tr[data-id]': e => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        this.oeffnen(+e.currentTarget.dataset.id);
                    }
                },
                'click [data-seite]': e => { this.seite = +e.currentTarget.dataset.seite; this.suchen(); },
                'click [data-action="paperless"]': () => this.stamm && window.open(this.stamm.paperlessUrl, '_blank'),
                'click [data-zur-liste]': () => this.zurListe(),
                'click [data-blaettern]': e => this.blaettern(+e.currentTarget.dataset.blaettern),
                'submit .bt-ar-form': e => { e.preventDefault(); this.speichern(); },
                'click [data-aehnlich]': () => this.aehnlich(),
                'click [data-editor]': e => this.imEditor(e.currentTarget),
                'click [data-fassung]': e => this.fassungZeigen(+e.currentTarget.dataset.fassung),
                'click .bt-ar-form .bt-chip button': e => this.mehrfachEntfernen(e.currentTarget.dataset.liste, e.currentTarget.dataset.wert),
                'click [data-vorschlag]': e => this.vorschlagUebernehmen(e.currentTarget.dataset),
                'submit .bt-ar-notizform': e => { e.preventDefault(); this.notizSpeichern(); },
                'click [data-notiz-weg]': e => this.notizLoeschen(+e.currentTarget.dataset.notizWeg),
                'click [data-hochladen]': () => this.$el.find('[data-dateien]').val('').trigger('click'),
                'change [data-dateien]': e => this.hochladenVorbereiten(e.currentTarget.files),
                'click [data-hoch-abbrechen]': () => this.hochladenSchliessen(),
                'submit .bt-ar-hochladen': e => { e.preventDefault(); this.hochladen(); },
                'click [data-ansicht]': e => this.ansichtAnwenden(+e.currentTarget.dataset.ansicht),
                'click [data-ansicht-weg]': e => this.ansichtLoeschen(+e.currentTarget.dataset.ansichtWeg),
                'click [data-ansicht-neu]': () => this.ansichtNeu(),
                'input .bt-ar-suche [name="q"]': e => this.woerterLaden(e.currentTarget.value),
            };
            this.wait(Espo.Ajax.getRequest('Betreuung/archiv/stammdaten').then(s => { this.stamm = s; }));
        }

        afterRender() {
            // Ereignisse an der Seite (bleibt über neues Zeichnen erhalten), je „Art Selektor“
            this.$el.off('.btArchiv');
            Object.entries(this.ereignisse).forEach(([schluessel, f]) => {
                const [art, ...sel] = schluessel.split(' ');

                this.$el.on(`${art}.btArchiv`, sel.join(' '), f);
            });

            if (!this.stamm.enabled) {
                this.$el.find('.bt-ar-listenansicht').html(`<div class="alert alert-warning">Das Archiv braucht die Verbindung zu
                    paperless (Administration → Integrationen).</div>`);

                return;
            }

            const g = this.gemerkt;
            const auswahl = (name, leer, liste, wert) => {
                const $s = this.$el.find(`.bt-ar-suche [name="${name}"], .bt-ar-hochladen [name="${name}"]`);

                $s.html([['', leer], ...liste].map(([k, t]) => `<option value="${esc(k)}"${String(k) === String(wert ?? '')
                    ? ' selected' : ''}>${esc(t)}</option>`).join(''));
                Suche.init($s.get(0));
            };
            const paare = l => l.map(x => [x.id, x.name]);

            this.$el.find('.bt-ar-suche [name="q"]').val(g.q || '');
            this.$el.find('.bt-ar-suche [name="von"]').val(g.von || '');
            this.$el.find('.bt-ar-suche [name="bis"]').val(g.bis || '');
            auswahl('person', 'Alle Personen', [...(this.stamm.admin ? [['ohne', 'Ohne Person']] : []), ...paare(this.stamm.personen)],
                g.ohnePerson ? 'ohne' : g.person);
            auswahl('korrespondent', 'Alle Korrespondenten', paare(this.stamm.korrespondenten), g.korrespondent);
            auswahl('typ', 'Alle Dokumenttypen', paare(this.stamm.typen), g.typ);
            auswahl('tag', 'Tag hinzufügen …', paare(this.stamm.tags));
            auswahl('sortierung', 'Treffergüte bzw. neueste', SORTIERUNG, g.sortierung);
            auswahl('hochPerson', this.stamm.admin ? 'Ohne Person (Posteingang)' : 'Betreute Person wählen …', paare(this.stamm.personen));
            // „toggle“ steigt nicht auf – an <details> selbst
            this.$el.find('.bt-ar-verlauf').on('toggle', e => e.currentTarget.open && this.verlaufLaden());
            this.chips();
            this.zeigeAnsichten();
            this.suchen();
            this.gewaehlt && this.oeffnen(this.gewaehlt);
        }

        /** Suche dieser Sitzung (zurück zur Liste, auch nach Neuladen) */
        lesen() {
            try {
                return JSON.parse(sessionStorage.getItem(SCHLUESSEL) || '{}') || {};
            } catch (e) {
                return {};
            }
        }

        filterGeaendert(el) {
            if (el.name === 'tag') {
                const id = +el.value;

                id && !this.filter.tags.includes(id) && this.filter.tags.push(id);
                Suche.setValue(el, '');
                this.chips();
            }

            this.seite = 1;
            this.suchen();
        }

        tagEntfernen(id) {
            this.filter.tags = this.filter.tags.filter(t => t !== id);
            this.chips();
            this.seite = 1;
            this.suchen();
        }

        chips() {
            const name = id => (this.stamm.tags.find(t => t.id === id) || {}).name || id;

            this.$el.find('.bt-ar-chips').html(this.filter.tags.map(t => `<span class="bt-chip">${esc(name(t))}<button type="button"
                data-tag="${t}" aria-label="Tag ${esc(name(t))} entfernen" title="entfernen">×</button></span>`).join(''));
        }

        parameter() {
            const $f = this.$el.find('.bt-ar-suche');
            const wert = n => String($f.find(`[name="${n}"]`).val() || '');
            const person = wert('person');

            return {q: wert('q'), person: person === 'ohne' ? '' : person, ohnePerson: person === 'ohne' ? 1 : '',
                korrespondent: wert('korrespondent'), typ: wert('typ'), tags: this.filter.tags.join(','), von: wert('von'),
                bis: wert('bis'), sortierung: wert('sortierung'), aehnlich: this.filter.aehnlich || '', seite: this.seite};
        }

        suchen() {
            const p = this.parameter();
            const nr = ++this.suchNr;

            try {
                sessionStorage.setItem(SCHLUESSEL, JSON.stringify({...p, aehnlich: ''}));
            } catch (e) {}

            this.$el.find('.bt-ar-anzahl').text('Suche …');

            return Espo.Ajax.getRequest('Betreuung/archiv', p).then(r => {
                nr === this.suchNr && this.zeigeListe(r);
            }).catch(() => this.$el.find('.bt-ar-anzahl').text('Die Suche hat nicht geklappt.'));
        }

        zeigeListe(r) {
            this.liste = r.liste.map(d => d.id);
            this.stand = r;
            const von = (r.seite - 1) * 50 + 1;
            const bis = von + r.liste.length - 1;
            const aehnlich = this.filter.aehnlich ? ' · ähnlich wie das gewählte Dokument · <a role="button" data-aehnlich-aus>aufheben</a>' : '';

            this.$el.find('.bt-ar-anzahl').html((r.anzahl ? `${von}–${bis} von ${r.anzahl.toLocaleString('de-DE')} Dokumenten`
                : 'Keine Dokumente') + aehnlich);
            this.$el.find('[data-aehnlich-aus]').on('click', () => { this.filter.aehnlich = null; this.seite = 1; this.suchen(); });
            this.$el.find('.bt-ar-tabelle tbody').html(r.liste.map(d => `<tr tabindex="0" data-id="${d.id}">
                <td><div class="bt-ar-titel">${esc(d.titel || 'ohne Titel')}</div>
                    ${d.tags.length ? `<div class="bt-ar-tags">${d.tags.map(esc).join(', ')}</div>` : ''}
                    ${d.stelle ? `<div class="bt-ar-stelle">${d.stelle}</div>` : ''}</td>
                <td class="bt-ar-schmal-aus">${d.personen.map(p => esc(p.name)).join('<br>')}</td>
                <td class="bt-ar-schmal-aus">${esc(d.korrespondent)}</td>
                <td class="bt-ar-schmal-aus">${esc(d.typ)}</td>
                <td>${esc(fmtDate(d.datum))}</td></tr>`).join('')
                || '<tr><td colspan="5" class="text-muted">Keine Treffer. Andere Wörter oder weniger Filter versuchen.</td></tr>');
            const knopf = (seite, text, label, aus) => `<button type="button" class="btn btn-default btn-sm" data-seite="${seite}"
                aria-label="${label}" title="${label}"${aus ? ' disabled' : ''}>${text}</button>`;

            this.$el.find('.bt-ar-seiten').html(r.seiten > 1 ? `${knopf(1, '«', 'Erste Seite', r.seite <= 1)}
                ${knopf(r.seite - 1, '‹', 'Vorherige Seite', r.seite <= 1)}<span class="small text-muted">Seite ${r.seite} von ${r.seiten}</span>
                ${knopf(r.seite + 1, '›', 'Nächste Seite', r.seite >= r.seiten)}${knopf(r.seiten, '»', 'Letzte Seite', r.seite >= r.seiten)}` : '');
            this.blaetternAnzeigen();
        }

        aehnlich() {
            this.filter.aehnlich = this.gewaehlt;
            this.seite = 1;
            this.suchen();
            this.zurListe();
        }

        zurListe() {
            this.gewaehlt = null;
            this.getRouter().navigate('#BetreuungArchiv', {trigger: false});
            this.$el.find('.bt-ar-detailansicht').addClass('hidden');
            this.$el.find('.bt-ar-suche, .bt-ar-listenansicht').removeClass('hidden');
            this.$el.find('.bt-ar-vorschau iframe').attr('src', 'about:blank');
        }

        /** Vor/Zurück durch die Treffer der Seite, an deren Ende auf die nächste bzw. vorige Seite */
        async blaettern(schritt) {
            let i = this.liste.indexOf(this.gewaehlt) + schritt;

            if (i < 0 && this.seite > 1) {
                this.seite--;
                await this.suchen();
                i = this.liste.length - 1;
            } else if (i >= this.liste.length && this.stand && this.seite < this.stand.seiten) {
                this.seite++;
                await this.suchen();
                i = 0;
            }

            this.liste[i] && this.oeffnen(this.liste[i]);
        }

        blaetternAnzeigen() {
            const i = this.liste.indexOf(this.gewaehlt);
            const seiten = this.stand ? this.stand.seiten : 1;

            this.$el.find('[data-blaettern="-1"]').prop('disabled', i < 0 || (i === 0 && this.seite <= 1));
            this.$el.find('[data-blaettern="1"]').prop('disabled', i < 0 || (i === this.liste.length - 1 && this.seite >= seiten));
        }

        oeffnen(id) {
            this.gewaehlt = id;
            this.getRouter().navigate(`#BetreuungArchiv/index/id=${id}`, {trigger: false});
            this.$el.find('.bt-ar-suche, .bt-ar-listenansicht').addClass('hidden');
            this.$el.find('.bt-ar-detailansicht').removeClass('hidden');
            this.$el.find('.bt-ar-vorschau iframe').attr('src', `?entryPoint=betreuungPaperlessVorschau&id=${id}`);
            this.$el.find('.bt-ar-form .panel-body').html('<span class="text-muted">Lade …</span>');
            this.$el.find('.bt-ar-fassungen').addClass('hidden');
            this.$el.find('.bt-ar-notizliste').empty();
            this.$el.find('.bt-ar-verlauf').prop('open', false).find('.panel-body').empty();
            this.blaetternAnzeigen();
            window.scrollTo(0, 0);
            Espo.Ajax.getRequest(`Betreuung/archiv/${id}`).then(d => this.zeigeFormular(d))
                .catch(() => this.$el.find('.bt-ar-form .panel-body').html('<span class="text-danger">Dokument nicht verfügbar.</span>'));
        }

        /** Fassungen (paperless: versions), neueste zuerst; Klick zeigt sie in der Vorschau */
        zeigeFassungen(d, gezeigt) {
            const $p = this.$el.find('.bt-ar-fassungen');

            if (d.fassungen.length < 2) {
                $p.addClass('hidden');

                return;
            }

            $p.removeClass('hidden').find('.panel-body').html(d.fassungen.map(f => `<div class="bt-ar-fassung${f.id === gezeigt ? ' gezeigt' : ''}">
                <div><div class="bt-ar-fassung-name">${esc(f.label || (f.erste ? 'Erste Fassung' : 'Fassung'))}${f.aktuell
                    ? ' <span class="label label-primary">aktuell</span>' : ''}</div>
                    <div class="small text-muted">${esc(zeit(f.datum))}</div></div>
                <span class="btn-group">
                    <button type="button" class="btn btn-default btn-sm" data-fassung="${f.id}" aria-pressed="${f.id === gezeigt}">Ansehen</button>
                    <a class="btn btn-default btn-sm" href="?entryPoint=betreuungPaperlessVorschau&id=${d.id}&art=download${f.aktuell ? ''
                        : `&version=${f.id}`}" title="Herunterladen" aria-label="Fassung herunterladen"><span class="fas fa-download"></span></a>
                </span></div>`).join(''));
        }

        fassungZeigen(fassung) {
            const aktuell = (this.dok.fassungen.find(f => f.aktuell) || {}).id;

            this.$el.find('.bt-ar-vorschau iframe').attr('src', `?entryPoint=betreuungPaperlessVorschau&id=${this.dok.id}${fassung === aktuell
                ? '' : `&version=${fassung}`}`);
            this.zeigeFassungen(this.dok, fassung);
        }

        zeigeFormular(d) {
            this.dok = d;
            this.mehrfach = {tags: d.tags.slice(), personen: d.personen.slice()};
            const opt = (liste, wert, leer) => [['', leer], ...liste].map(([k, t]) => `<option value="${esc(k)}"${String(k) === String(wert ?? '')
                ? ' selected' : ''}>${esc(t)}</option>`).join('');
            const paare = l => l.map(x => [x.id, x.name]);
            const $b = this.$el.find('.bt-ar-form .panel-body');

            $b.html(`
                <div class="form-group"><label for="bt-ar-titel">Titel</label>
                    <input id="bt-ar-titel" class="form-control" name="titel" value="${esc(d.titel)}" required maxlength="128"></div>
                <div class="form-group"><label for="bt-ar-datum">Datum des Dokuments</label>
                    <input id="bt-ar-datum" type="date" class="form-control" name="datum" value="${esc(d.datum)}" required></div>
                <div class="form-group"><label>Korrespondent</label>
                    <select name="korrespondent" aria-label="Korrespondent">${opt(paare(this.stamm.korrespondenten), d.korrespondent, '– keiner –')}</select></div>
                <div class="form-group"><label>Dokumenttyp</label>
                    <select name="typ" aria-label="Dokumenttyp">${opt(paare(this.stamm.typen), d.typ, '– keiner –')}</select></div>
                <div class="form-group"><label>Betreute Personen</label><div data-chips="personen"></div>
                    <select data-hinzu="personen" aria-label="Person hinzufügen">${opt(paare(this.stamm.personen), '', 'Person hinzufügen …')}</select></div>
                <div class="form-group"><label>Vorgang</label>
                    <select name="vorgang" aria-label="Vorgang"><option value="">– keiner –</option></select></div>
                <div class="form-group"><label>Tags</label><div data-chips="tags"></div>
                    <select data-hinzu="tags" aria-label="Tag hinzufügen">${opt(paare(this.stamm.tags), '', 'Tag hinzufügen …')}</select></div>
                <div class="small text-muted">${[`Nr. ${d.id}`, d.datei, d.seiten ? `${d.seiten} ${d.seiten === 1 ? 'Seite' : 'Seiten'}` : ''].filter(Boolean).map(esc).join(' · ')}
                    ${d.vomBuero ? ` · <span title="Im Büro erstellt und abgelegt: erscheint nicht im Posteingang und löst keine Frist aus">vom Büro abgelegt</span>` : ''}</div>
                <div class="bt-ar-vorschlaege" aria-live="polite"></div>
                <div class="bt-ar-knoepfe">
                    <button type="submit" class="btn btn-primary">Speichern</button>
                    <button type="button" class="btn btn-default" data-editor
                        title="Formular ausfüllen, markieren, kommentieren – gespeichert wird als neue Fassung, das Original bleibt erhalten">
                        <span class="fas fa-pen fa-sm"></span> Im Editor öffnen</button>
                    <button type="button" class="btn btn-default" data-aehnlich>Ähnliche Dokumente</button>
                    <a class="btn btn-default" href="?entryPoint=betreuungPaperlessVorschau&id=${d.id}&art=download">
                        <span class="fas fa-download fa-sm"></span> Herunterladen</a>
                    ${d.crmId ? `<a class="btn btn-default" href="#Document/view/${esc(d.crmId)}" title="Das Dokument mit Verlauf und Verknüpfungen im Büro">Im Büro öffnen</a>` : ''}
                </div>`);

            $b.find('select').each((i, el) => Suche.init(el));
            $b.find('[data-hinzu]').on('change', e => {
                const liste = e.currentTarget.dataset.hinzu;
                const wert = e.currentTarget.value;

                if (wert) {
                    const v = liste === 'tags' ? +wert : wert;

                    this.mehrfach[liste].includes(v) || this.mehrfach[liste].push(v);
                    Suche.setValue(e.currentTarget, '');
                    this.zeigeMehrfach(liste);
                }
            });
            ['tags', 'personen'].forEach(l => this.zeigeMehrfach(l));
            this.zeigeFassungen(d, (d.fassungen.find(f => f.aktuell) || {}).id);
            this.zeigeNotizen(d.notizen);
            this.vorschlaegeLaden(d.id);
        }

        zeigeMehrfach(liste) {
            const quelle = liste === 'tags' ? this.stamm.tags : this.stamm.personen;
            const name = w => (quelle.find(x => String(x.id) === String(w)) || {}).name || w;

            this.$el.find(`[data-chips="${liste}"]`).html(this.mehrfach[liste].map(w => `<span class="bt-chip">${esc(name(w))}<button type="button"
                data-liste="${liste}" data-wert="${esc(w)}" aria-label="${esc(name(w))} entfernen" title="entfernen">×</button></span>`).join(''));
            liste === 'personen' && this.vorgaengeLaden();
        }

        mehrfachEntfernen(liste, wert) {
            this.mehrfach[liste] = this.mehrfach[liste].filter(w => String(w) !== String(wert));
            this.zeigeMehrfach(liste);
        }

        /** Vorgänge der gewählten Personen zur Auswahl; der bisherige bleibt gewählt, solange er dazu passt */
        vorgaengeLaden() {
            const $s = this.$el.find('.bt-ar-form [name="vorgang"]');
            const bisher = String($s.val() || (this.dok.vorgang || {}).id || '');
            const personen = this.mehrfach.personen;
            const fuellen = liste => {
                $s.html(`<option value="">– keiner –</option>${liste.map(c => `<option value="${esc(c.id)}"${c.id === bisher ? ' selected' : ''}>
                    ${esc(c.name)}${c.betreuterName ? ' · ' + esc(c.betreuterName) : ''}</option>`).join('')}`);
                Suche.init($s.get(0));
            };

            if (!personen.length) {
                fuellen([]);

                return;
            }

            Espo.Ajax.getRequest('Case', {select: 'id,name,betreuterName', maxSize: 200, orderBy: 'name',
                where: [{type: 'in', attribute: 'betreuterId', value: personen}]}).then(r => fuellen(r.list)).catch(() => fuellen([]));
        }

        speichern() {
            const $f = this.$el.find('.bt-ar-form');
            const wert = n => String($f.find(`[name="${n}"]`).val() || '');
            const daten = {titel: wert('titel').trim(), datum: wert('datum'), korrespondent: wert('korrespondent') || null,
                typ: wert('typ') || null, tags: this.mehrfach.tags, personen: this.mehrfach.personen, vorgang: wert('vorgang') || null};

            if (!daten.titel || !daten.datum) {
                Espo.Ui.warning('Bitte Titel und Datum angeben.');

                return;
            }

            const $knopf = $f.find('[type="submit"]').prop('disabled', true);

            Espo.Ajax.putRequest(`Betreuung/archiv/${this.gewaehlt}`, daten).then(d => {
                Espo.Ui.success('Gespeichert.');
                this.zeigeFormular(d);
                this.suchen();
            }).catch(() => $knopf.prop('disabled', false));
        }

        // ---- Ansichten (gespeicherte Suchen, je Nutzer in den Einstellungen) ----

        ansichten() {
            return (this.getPreferences().get('betreuungArchivAnsichten') || []).filter(a => a && a.name);
        }

        zeigeAnsichten() {
            const liste = this.ansichten();

            this.$el.find('.bt-ar-ansichten').html(`${liste.map((a, i) => `<span class="bt-chip bt-ar-ansicht"><button type="button"
                class="bt-ar-ansicht-name" data-ansicht="${i}" title="Suche „${esc(a.name)}“ anwenden">${esc(a.name)}</button><button type="button"
                data-ansicht-weg="${i}" aria-label="Ansicht ${esc(a.name)} löschen" title="löschen">×</button></span>`).join('')}
                <button type="button" class="btn btn-text btn-sm" data-ansicht-neu title="Die aktuelle Suche mit allen Filtern unter einem Namen merken">
                    <span class="fas fa-plus fa-sm"></span> Suche merken</button>`);
        }

        ansichtSpeichern(liste) {
            return this.getPreferences().save({betreuungArchivAnsichten: liste}, {patch: true}).then(() => this.zeigeAnsichten());
        }

        ansichtNeu() {
            const name = (window.prompt('Name der Ansicht, z. B. „Bescheide Jobcenter“') || '').trim().slice(0, 60);

            if (!name) {
                return;
            }

            const {seite, aehnlich, ...filter} = this.parameter();

            this.ansichtSpeichern([...this.ansichten().filter(a => a.name !== name), {name, filter}])
                .then(() => Espo.Ui.success(`Ansicht „${name}“ gemerkt.`));
        }

        ansichtAnwenden(i) {
            const a = this.ansichten()[i];

            if (!a) {
                return;
            }

            const f = a.filter || {};
            const $f = this.$el.find('.bt-ar-suche');

            $f.find('[name="q"]').val(f.q || '');
            $f.find('[name="von"]').val(f.von || '');
            $f.find('[name="bis"]').val(f.bis || '');
            Suche.setValue($f.find('[name="person"]').get(0), f.ohnePerson ? 'ohne' : (f.person || ''));
            ['korrespondent', 'typ', 'sortierung'].forEach(n => Suche.setValue($f.find(`[name="${n}"]`).get(0), f[n] || ''));
            this.filter.tags = String(f.tags || '').split(',').filter(Boolean).map(Number);
            this.filter.aehnlich = null;
            this.chips();
            this.seite = 1;
            this.suchen();
        }

        ansichtLoeschen(i) {
            const a = this.ansichten()[i];

            a && this.ansichtSpeichern(this.ansichten().filter((x, j) => j !== i)).then(() => Espo.Ui.success(`Ansicht „${a.name}“ gelöscht.`));
        }

        // ---- Wortvorschläge beim Tippen (Server liefert nur Administratoren welche) ----

        woerterLaden(text) {
            clearTimeout(this.woerterUhr);

            if (!this.stamm.admin) {
                return;
            }

            const wort = (text.split(/\s+/).pop() || '').replace(/[^\p{L}\p{N}-]/gu, '');

            this.woerterUhr = setTimeout(() => wort.length >= 2 && Espo.Ajax.getRequest('Betreuung/archiv/woerter', {q: wort}).then(liste => {
                const vorne = text.slice(0, text.length - (text.split(/\s+/).pop() || '').length);

                this.$el.find('#bt-ar-woerter').html(liste.map(w => `<option value="${esc(vorne + w)}"></option>`).join(''));
            }).catch(() => {}), 250);
        }

        // ---- Vorschläge von paperless ----

        vorschlaegeLaden(id) {
            Espo.Ajax.getRequest(`Betreuung/archiv/${id}/vorschlaege`).then(v => {
                if (this.dok?.id !== id) {
                    return;
                }

                const name = (liste, x) => (liste.find(e => e.id === x) || {}).name;
                const knopf = (art, wert, text, titel) => `<button type="button" class="btn btn-default btn-sm" data-vorschlag="${art}"
                    data-wert="${esc(wert)}" title="${esc(titel)}">${esc(text)}</button>`;
                const d = this.dok;
                const k = [
                    ...v.typen.filter(t => t !== d.typ && name(this.stamm.typen, t)).map(t => knopf('typ', t, name(this.stamm.typen, t), 'Dokumenttyp übernehmen')),
                    ...v.korrespondenten.filter(t => t !== d.korrespondent && name(this.stamm.korrespondenten, t))
                        .map(t => knopf('korrespondent', t, name(this.stamm.korrespondenten, t), 'Korrespondent übernehmen')),
                    ...v.tags.filter(t => !this.mehrfach.tags.includes(t) && name(this.stamm.tags, t))
                        .map(t => knopf('tags', t, '+ ' + name(this.stamm.tags, t), 'Tag hinzufügen')),
                    ...v.daten.filter(x => x !== d.datum).slice(0, 3).map(x => knopf('datum', x, fmtDate(x), 'Als Datum des Dokuments übernehmen')),
                ];

                this.$el.find('.bt-ar-vorschlaege').html(k.length ? `<div class="text-muted small">Vorschläge von paperless</div>${k.join('')}` : '');
            }).catch(() => {});
        }

        vorschlagUebernehmen({vorschlag, wert}) {
            const $f = this.$el.find('.bt-ar-form');

            if (vorschlag === 'tags') {
                this.mehrfach.tags.includes(+wert) || this.mehrfach.tags.push(+wert);
                this.zeigeMehrfach('tags');
            } else if (vorschlag === 'datum') {
                $f.find('[name="datum"]').val(wert).trigger('change');
            } else {
                Suche.setValue($f.find(`[name="${vorschlag}"]`).get(0), wert);
            }

            this.$el.find(`[data-vorschlag="${vorschlag}"][data-wert="${wert}"]`).remove();
            Espo.Ui.notify('Übernommen – mit „Speichern“ sichern.', 'info', 2500);
        }

        /** Im Editor (ONLYOFFICE) öffnen; das Büro legt das Dokument dazu bei Bedarf an */
        imEditor(knopf) {
            knopf.disabled = true;
            Espo.Ajax.postRequest(`Betreuung/archiv/${this.gewaehlt}/editor`).then(r => {
                this.dok.crmId = r.dokumentId;
                Editor.oeffnen(this.getRouter(), r.dokumentId);
            }).finally(() => { knopf.disabled = false; });
        }

        // ---- Notizen ----

        zeigeNotizen(liste) {
            this.$el.find('.bt-ar-notizliste').html(liste.length ? liste.map(n => `<div class="bt-ar-notiz">
                <div class="bt-ar-notiz-kopf"><span class="small text-muted">${esc(ortszeit(n.datum))}${n.von ? ' · ' + esc(n.von) : ''}</span>
                    ${n.eigene || this.stamm.admin ? `<button type="button" class="btn btn-text btn-sm" data-notiz-weg="${n.id}"
                        aria-label="Notiz löschen" title="Notiz löschen"><span class="fas fa-trash-alt fa-sm"></span></button>` : ''}</div>
                <div class="bt-ar-notiz-text">${esc(n.text)}</div></div>`).join('') : '<div class="text-muted small">Keine Notizen.</div>');
        }

        notizSpeichern() {
            const $t = this.$el.find('.bt-ar-notizform [name="notiz"]');
            const text = String($t.val() || '').trim();

            if (!text) {
                return;
            }

            const $k = this.$el.find('.bt-ar-notizform [type="submit"]').prop('disabled', true);

            Espo.Ajax.postRequest(`Betreuung/archiv/${this.gewaehlt}/notiz`, {text}).then(liste => {
                $t.val('');
                this.zeigeNotizen(liste);
            }).finally(() => $k.prop('disabled', false));
        }

        notizLoeschen(notiz) {
            this.confirm('Diese Notiz löschen?', () => Espo.Ajax.deleteRequest(`Betreuung/archiv/${this.gewaehlt}/notiz/${notiz}`)
                .then(liste => this.zeigeNotizen(liste)));
        }

        // ---- Verlauf ----

        verlaufLaden() {
            const $b = this.$el.find('.bt-ar-verlauf .panel-body');
            const id = this.gewaehlt;

            $b.html('<span class="text-muted small">Lade …</span>');
            Espo.Ajax.getRequest(`Betreuung/archiv/${id}/verlauf`).then(liste => {
                id === this.gewaehlt && $b.html(liste.map(e => `<div class="bt-ar-eintrag"><div class="small text-muted">${esc(ortszeit(e.datum))}
                    ${e.von ? ' · ' + esc(e.von) : ''}</div><div>${esc(e.text)}</div></div>`).join('') || '<span class="text-muted small">Kein Verlauf.</span>');
            }).catch(() => $b.html('<span class="text-muted small">Der Verlauf ist nicht verfügbar.</span>'));
        }

        // ---- Hochladen ----

        hochladenVorbereiten(dateien) {
            const liste = [...(dateien || [])];
            const zuGross = liste.filter(f => f.size > HOECHSTENS);

            if (!liste.length) {
                return;
            }
            if (zuGross.length) {
                Espo.Ui.warning(`Zu groß (höchstens 30 MB): ${zuGross.map(f => f.name).join(', ')}`);

                return;
            }

            this.hochDateien = liste;
            const $f = this.$el.find('.bt-ar-hochladen').removeClass('hidden');

            $f.find('.bt-ar-hoch-dateien').html(`<strong>${liste.length === 1 ? '1 Datei' : liste.length + ' Dateien'}:</strong> `
                + liste.map(f => esc(f.name)).join(', '));
            Suche.setValue($f.find('[name="hochPerson"]').get(0), this.parameter().person || '');
        }

        hochladenSchliessen() {
            this.hochDateien = [];
            this.$el.find('.bt-ar-hochladen').addClass('hidden');
        }

        async hochladen() {
            const person = String(this.$el.find('.bt-ar-hochladen [name="hochPerson"]').val() || '');

            if (!person && !this.stamm.admin) {
                Espo.Ui.warning('Bitte eine betreute Person wählen.');

                return;
            }

            const $k = this.$el.find('.bt-ar-hochladen [type="submit"]').prop('disabled', true);
            const base64 = f => new Promise((ok, fehler) => {
                const r = new FileReader();

                r.onload = () => ok(String(r.result).split(',')[1] || '');
                r.onerror = fehler;
                r.readAsDataURL(f);
            });
            let fertig = 0;

            try {
                for (const f of this.hochDateien) {
                    Espo.Ui.notify(`Lade hoch … ${fertig + 1} von ${this.hochDateien.length}`);
                    await Espo.Ajax.postRequest('Betreuung/archiv/hochladen', {name: f.name, inhalt: await base64(f), person}, {timeout: 0});
                    fertig++;
                }
                Espo.Ui.success(`${fertig === 1 ? 'Die Datei wird' : fertig + ' Dateien werden'} in paperless verarbeitet und erscheinen gleich im Posteingang.`);
                this.hochladenSchliessen();
            } catch (e) {
                Espo.Ui.error(`Hochladen abgebrochen nach ${fertig} von ${this.hochDateien.length} Dateien.`);
            } finally {
                $k.prop('disabled', false);
            }
        }
    };
});
