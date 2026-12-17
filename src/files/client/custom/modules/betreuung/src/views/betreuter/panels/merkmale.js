/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Stammblatt-Merkmale“ eines Bereichs (clientDefs: bereich): alle Katalogzeilen mit Ist-Stand, Ressourcen,
 * Wunsch, Ziel/Maßnahme, Quelle und Status; unerfasste Zeilen blass. Klick auf eine Zeile erfasst bzw. bearbeitet sie,
 * „+ eigenes Merkmal“ legt eine Zeile außerhalb des Katalogs an. Zeilen mit Rollen (z. B. Hausarzt, Vermieter) zeigen die
 * Beteiligten der Person in diesen Rollen („Rolle (Zusatz): Name“); „+“ in der Zeile verknüpft weitere. Je Zeile gilt der
 * heutige Stand (Zeitraum „von – offen“ wie im Verlauf, Nachweise als Büroklammer); „Neuer Stand“ beendet ihn am Vortag, „Verlauf“ zeigt frühere.
 * Aufgaben der Zeile stehen unter dem Merkmal; „+ Aufgaben“ legt sie aus einer passenden Aufgabenvorlage an (in einen
 * bestehenden Vorgang), „+ Aufgabe“ eine einzelne, „Frist“ eine Aufgabe vor dem „bis“-Datum des Stands (ADR 0001: Arbeit
 * ist Aufgabe). Der Themen-Vorgang der Zeile steht dabei; fehlt er, legt „+ Vorgang“ ihn aus dem Standardvorgang an.
 */
define('betreuung:views/betreuter/panels/merkmale', ['views/record/panels/bottom', 'helpers/record-modal', 'betreuung:symbol'],
    function (BottomPanel, RecordModal, Symbole) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    // „nicht erforderlich“ ausgeschrieben – ein „–“ hielt man für einen leeren Wert (Wunsch des Nutzers, 17.12.2026)
    const zeichen = {'bestätigt': '✓', 'offen': '?', 'nicht erforderlich': 'nicht erforderlich'};
    const text = s => esc(s).replace(/\n/g, '<br>');
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const heute = () => new Date().toLocaleDateString('sv-SE');
    const vorher = (iso, tage) => { const d = new Date(iso + 'T12:00:00'); d.setDate(d.getDate() - tage); return d.toISOString().slice(0, 10); };

    return class extends BottomPanel {

        templateContent = `
            <div class="bt-merk"><span class="text-muted">Lade …</span></div>
            <style>.bt-merk table { margin-bottom: 4px; table-layout: fixed; } .bt-merk td, .bt-merk th { vertical-align: top; }
                .bt-merk tr[data-zeile] { cursor: pointer; } .bt-merk tr.bt-leer td:nth-child(2), .bt-merk tr.bt-leer td:nth-child(4) { opacity: .5; }
                .bt-merk tr.bt-leer td:first-child { opacity: .75; }
                .bt-merk tr.bt-alt td { border-top: 0; background: var(--table-bg-accent); }
                .bt-merk .bt-abschnitt + .bt-abschnitt { margin-top: 6px; }
                .bt-merk .bt-abschnitt-titel { font-size: 11px; text-transform: uppercase; letter-spacing: .02em; opacity: .6; } .bt-merk .bt-qs { white-space: nowrap; }
                .bt-karten { display: grid; grid-template-columns: repeat(auto-fill, minmax(440px, 1fr)); gap: 12px; margin-bottom: 8px; }
                .bt-karte { border: 1px solid var(--default-border-color); border-radius: 6px; padding: 10px 12px; min-width: 0; }
                .bt-karte.bt-leer { border-style: dashed; }
                .bt-karte-kopf { display: flex; align-items: baseline; gap: 8px; margin-bottom: 6px; }
                .bt-karte-kopf .bt-zeile-menue { order: 3; margin-left: auto; } .bt-karte-titel { font-weight: 600; color: inherit; }
                .bt-karte-kopf .bt-qs { white-space: normal; } .bt-karte-kopf .bt-qs > div, .bt-karte-kopf .bt-qs > button { display: inline !important; margin-left: 6px; }
                .bt-karte-rumpf { display: flex; gap: 12px; } .bt-karte-haupt { flex: 1 1 auto; min-width: 0; } .bt-karte-seite { flex: 0 0 34%; min-width: 0; }
                .bt-karte-seite:empty, .bt-karte-seite:has(> .bt-bet-zeile:empty) { display: none; }
                .bt-felder { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 2px 12px; margin-bottom: 6px; }
                .bt-feld { margin-bottom: 4px; } .bt-feld .control-label { margin-bottom: 0; opacity: .7; } .bt-feld .none-value { opacity: .45; }
                .bt-liste { margin-bottom: 6px; } .bt-liste ul { list-style: none; padding: 0; margin: 2px 0 0; }
                .bt-liste li[data-angabe], .bt-liste li[data-ziel] { cursor: pointer; padding: 1px 0; }
                .bt-liste li[data-angabe]:hover, .bt-liste li[data-ziel]:hover { text-decoration: underline dotted; }
                .bt-einsch { cursor: pointer; border-top: 1px dashed var(--default-border-color); padding-top: 4px; margin-top: 4px; }
                .bt-karte .bt-alt { padding: 2px 0; cursor: pointer; }
                @media (max-width: 600px) { .bt-karten { grid-template-columns: 1fr; } .bt-karte-rumpf { flex-direction: column; } }</style>`

        setup() {
            super.setup();
            this.bereich = this.defs.bereich;
            this.offen = {};
            this.darf = this.getAcl().check('BetreuungMerkmal', 'create');
            this.listenTo(this.model, 'bt-beteiligte bt-aufgaben', () => this.isRendered() && this.laden());
            this.buttonList = this.darf ? [
                {action: 'eigenes', title: 'Eigenes Merkmal', iconHtml: '<span class="fas fa-plus"></span>'},
            ] : [];
        }

        afterRender() {
            this.$el.find('.bt-merk').on('click', 'tr[data-zeile], .bt-karte[data-zeile]', e => {
                const $ziel = $(e.target);

                if ($ziel.closest('a[href], .dropdown-toggle, .bt-feld').length) {
                    return;
                }

                const z = this.zeilen[e.currentTarget.dataset.zeile];
                const karte = e.currentTarget.classList.contains('bt-karte');

                if ($ziel.closest('[data-ziel-neu]').length) {
                    this.zielNeu(z);
                } else if ($ziel.closest('[data-ziel]').length) {
                    new RecordModal().showDetail(this, {entityType: 'BetreuungZiel', id: $ziel.closest('[data-ziel]').get(0).dataset.ziel,
                        afterSave: () => this.laden(), afterDestroy: () => this.laden()});
                } else if ($ziel.closest('[data-angabe-neu]').length) {
                    this.angabeNeu($ziel.closest('[data-angabe-neu]').get(0).dataset.angabeNeu);
                } else if ($ziel.closest('[data-angabe]').length) {
                    new RecordModal().showDetail(this, {entityType: 'BetreuungAngabe', id: $ziel.closest('[data-angabe]').get(0).dataset.angabe,
                        afterSave: () => this.laden(), afterDestroy: () => this.laden()});
                } else if ($ziel.closest('[data-beteiligt]').length) {
                    this.beteiligte(z);
                } else if ($ziel.closest('[data-vorlage]').length) {
                    this.createView('aufgabenAusVorlage', 'betreuung:views/modals/aufgaben-aus-vorlage', {
                        personId: this.model.id, bereich: this.bereich, merkmal: z.merkmal,
                        nachher: () => this.model.trigger('bt-aufgaben'),
                    }, v => v.render());
                } else if ($ziel.closest('[data-thema]').length) {
                    this.createView('vorgaengeAusStammdaten', 'betreuung:views/modals/vorgaenge-aus-stammdaten', {
                        personId: this.model.id, kennungen: z.standardvorgaenge.map(v => v.kennung),
                        nachher: () => this.model.trigger('bt-aufgaben'),
                    }, v => v.render());
                } else if ($ziel.closest('[data-aufgabe]').length) {
                    this.aufgabe(z);
                } else if ($ziel.closest('[data-frist]').length) {
                    this.frist(z);
                } else if ($ziel.closest('[data-neu-stand]').length) {
                    this.neuerStand(z);
                } else if ($ziel.closest('[data-verlauf]').length) {
                    this.offen[z.merkmal] = !this.offen[z.merkmal];
                    this.zeige(this.zeilen);
                } else if ($ziel.closest('[data-alt]').length) {
                    this.oeffne({id: $ziel.closest('[data-alt]').get(0).dataset.alt});
                } else if (!karte || $ziel.closest('[data-oeffnen]').length) {
                    this.oeffne(z);
                }
            });
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        actionEigenes() {
            this.oeffne({id: null, merkmal: ''});
        }

        async oeffne(z) {
            const helfer = new RecordModal();

            if (z.id) {
                await helfer.showDetail(this, {entityType: 'BetreuungMerkmal', id: z.id, afterSave: () => this.laden(),
                    afterDestroy: () => this.laden()});

                return;
            }

            if (!this.darf) {
                return;
            }

            await helfer.showCreate(this, {
                entityType: 'BetreuungMerkmal',
                attributes: {betreuterId: this.model.id, betreuterName: this.model.get('name'), bereich: this.bereich,
                    merkmal: z.merkmal, ...this.vorgangVon(z)},
                afterSave: () => this.laden(),
            });
        }

        /** Vorbelegung des Merkmal-Formulars: Vorgang der Zeile (offener Themen-Vorgang) und Beteiligte der Zeile. */
        vorgangVon(z) {
            const v = (z.vorgaenge || []).find(c => c.status !== 'Abgeschlossen');
            const je = typ => (z.beteiligte || []).filter(b => b.typ === typ);
            // die Beteiligten der Zeile stehen gleich als ausgewählt im Formular
            const beteiligte = {
                institutionenIds: je('Account').map(b => b.id), institutionenNames: Object.fromEntries(je('Account').map(b => [b.id, b.name])),
                kontakteIds: je('Contact').map(b => b.id), kontakteNames: Object.fromEntries(je('Contact').map(b => [b.id, b.name])),
            };

            return {...beteiligte, ...(v ? {vorgangId: v.id, vorgangName: v.name} : {})};
        }

        /** Einzelne Aufgabe zur Zeile – im Themen-Vorgang der Zeile (sonst an der Person), mit den Beteiligten der Zeile. */
        async aufgabe(z) {
            const vorgang = z.vorgaenge.find(c => c.status !== 'Abgeschlossen');
            const ids = typ => z.beteiligte.filter(b => b.typ === typ);

            await new RecordModal().showCreate(this, {
                entityType: 'Task',
                attributes: {status: 'Not Started', parentType: vorgang ? 'Case' : 'Betreuter', parentId: vorgang ? vorgang.id : this.model.id,
                    parentName: vorgang ? vorgang.name : this.model.get('name'), betreuterId: this.model.id, betreuterName: this.model.get('name'),
                    stammblattBereich: this.bereich, stammblattMerkmal: z.merkmal,
                    institutionenIds: ids('Account').map(b => b.id), institutionenNames: Object.fromEntries(ids('Account').map(b => [b.id, b.name])),
                    kontakteIds: ids('Contact').map(b => b.id), kontakteNames: Object.fromEntries(ids('Contact').map(b => [b.id, b.name])),
                    assignedUserId: this.model.get('assignedUserId'), assignedUserName: this.model.get('assignedUserName')},
                afterSave: () => this.model.trigger('bt-aufgaben'),
            });
        }

        /** Fristaufgabe vor dem Ende des Stands (sechs Wochen vorher, frühestens heute) – eine Aufgabe, kein Vorgang. */
        async frist(z) {
            const faellig = [vorher(z.bis, 42), heute()].sort().pop();

            await new RecordModal().showCreate(this, {
                entityType: 'Task',
                attributes: {name: `Ablauf prüfen: ${z.merkmal} (bis ${datum(z.bis)})`, dateEndDate: faellig, status: 'Not Started',
                    fristart: 'Sonstiges', parentType: 'Betreuter', parentId: this.model.id, parentName: this.model.get('name'),
                    betreuterId: this.model.id, betreuterName: this.model.get('name'), stammblattBereich: this.bereich,
                    stammblattMerkmal: z.merkmal, description: `Gültig bis ${datum(z.bis)}: ${z.istStand}`,
                    assignedUserId: this.model.get('assignedUserId'), assignedUserName: this.model.get('assignedUserName')},
                afterSave: () => this.model.trigger('bt-aufgaben'),
            });
        }

        async neuerStand(z) {
            const felder = ['istStand', 'ressourcen', 'wunsch', 'quelle', 'status'];
            const attribute = {betreuterId: this.model.id, betreuterName: this.model.get('name'), bereich: this.bereich,
                merkmal: z.merkmal, gueltigAb: heute(), vorgaengerId: z.id, vorgaengerName: z.merkmal, ...this.vorgangVon(z)};

            felder.forEach(f => attribute[f] = z[f]);
            await new RecordModal().showCreate(this, {entityType: 'BetreuungMerkmal', attributes: attribute, afterSave: () => this.laden()});
        }

        beteiligte(z) {
            this.createView('beteiligung', 'betreuung:views/modals/beteiligung', {
                personId: this.model.id,
                rollen: z.rollen,
                // alle Panels mit Beteiligten (andere Bereiche, Listen unter Allgemein) neu laden
                nachSpeichern: () => this.model.trigger('bt-beteiligte'),
            }, v => v.render());
        }

        laden() {
            const vorlagen = this.vorlagen ? Promise.resolve(this.vorlagen)
                : this.getAcl().check('Task', 'create') && this.getAcl().checkScope('BetreuungAufgabenvorlage')
                    ? Espo.Ajax.getRequest('Betreuung/aufgabenvorlagen').then(r => r.liste).catch(() => []) : Promise.resolve([]);

            Promise.all([Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/merkmale`, {bereich: this.bereich}), vorlagen])
                .then(([r, v]) => {
                    this.vorlagen = v;
                    this.darstellung = r.darstellung;
                    this.zeige(r.zeilen);
                })
                .catch(() => this.$el.find('.bt-merk').html('<span class="text-danger">Merkmale konnten nicht geladen werden.</span>'));
        }

        zeige(zeilen) {
            this.zeilen = zeilen;
            this.darstellung === 'karten' ? this.zeigeKarten(zeilen) : this.zeigeTabelle(zeilen);
        }

        /** Bausteine beider Darstellungen: Inhalt, Aktionsmenü, Beteiligte/Vorgänge/Aufgaben, Quelle/Status. */
        teile() {
            const bearbeiten = this.getAcl().checkModel(this.model, 'edit');
            // Abschnitte je Inhalt (nur gefüllte)
            const ABSCHNITTE = [['istStand', 'Ist-Stand'], ['ressourcen', 'Ressourcen / Selbstständigkeit'], ['wunsch', 'Wunsch der Person']];
            const inhalt = z => ABSCHNITTE.filter(([f]) => (z[f] || '').trim()).map(([f, titel]) => `<div class="bt-abschnitt">
                    <div class="bt-abschnitt-titel">${titel}</div><div>${text(z[f])}</div></div>`).join('')
                // Eintrag ohne Text: sagen, was fehlt, mit dem Zeitraum wie im Verlauf (statt eines bloßen „–“)
                || `<span class="text-muted small">${z.id ? `${z.seit ? datum(z.seit) : '…'} – ${z.bis ? datum(z.bis) : 'offen'}: noch keine Einschätzung`
                    : 'noch nicht erfasst'}</span>`;
            const aufgabe = this.getAcl().check('Task', 'create');
            const eintrag = (attr, icon, text, titel = '') => `<li><a role="button" ${attr} title="${esc(titel)}">
                <span class="fas fa-${icon} fa-sm fa-fw"></span> ${text}</a></li>`;
            const aktionen = z => [
                !z.vorgaenge.length && z.standardvorgaenge.length && this.getAcl().check('Case', 'create')
                    ? eintrag('data-thema', 'folder-plus', 'Vorgang zum Thema anlegen', z.standardvorgaenge.map(v => v.name).join(', ')) : '',
                aufgabe && (this.vorlagen || []).some(v => v.stammblattBereich === this.bereich && v.stammblattMerkmal === z.merkmal)
                    ? eintrag('data-vorlage', 'list-check', 'Aufgaben aus Vorlage') : '',
                aufgabe ? eintrag('data-aufgabe', 'plus', 'Aufgabe anlegen') : '',
                aufgabe && z.bis ? eintrag('data-frist', 'bell', `Frist vor Ablauf (${datum(z.bis)})`) : '',
                z.rollen.length && bearbeiten ? eintrag('data-beteiligt', 'user-plus', `Beteiligte/n: ${esc(z.rollen.join(', '))}`) : '',
            ].join('');
            const beteiligte = z => `<div class="bt-bet-zeile small">
                ${z.beteiligte.map(b => `<div><a href="#${b.typ}/view/${esc(b.id)}">${Symbole.html(this, b.typ)}${esc(b.anzeige)}</a></div>`).join('')}
                ${z.vorgaenge.map(c => `<div><a href="#Case/view/${esc(c.id)}"><span class="fas fa-briefcase fa-sm"></span>
                    ${esc(c.name)}</a></div>`).join('')}
                ${z.aufgaben.map(a => `<div><a href="#Task/view/${esc(a.id)}"><span class="fas fa-${a.status === 'Completed' ? 'check' : 'tasks'} fa-sm"></span>
                    ${esc(a.name)}</a> <span class="text-muted">${a.status === 'Completed' ? '– ' + esc(a.ergebnis) : (a.faellig ? 'bis ' + datum(a.faellig) : '')}</span></div>`).join('')}
                </div>`;
            const menue = z => {
                const inhalt = aktionen(z);

                return inhalt ? `<div class="btn-group bt-zeile-menue" style="float: right">
                    <button type="button" class="btn btn-link btn-xs dropdown-toggle" data-toggle="dropdown" title="Aktionen zur Zeile"
                        style="padding: 0 4px"><span class="fas fa-ellipsis-h"></span></button>
                    <ul class="dropdown-menu dropdown-menu-right">${inhalt}</ul></div>` : '';
            };
            const quelleStatus = z => `${esc(z.quelle.join(', '))}${z.status ? ' · ' + esc(zeichen[z.status] || z.status) : ''}
                ${z.seit || z.bis ? `<div class="small text-muted" title="Zeitraum des heutigen Stands">${z.seit ? datum(z.seit) : '…'} – ${z.bis
                    ? datum(z.bis) : 'offen'}</div>` : ''}
                ${z.nachweise.map(d => `<div class="small"><a href="#Document/view/${esc(d.id)}" title="Nachweis">
                    <span class="fas fa-paperclip fa-sm"></span> ${esc(d.name)}</a></div>`).join('')}
                ${z.id && this.darf ? `<button type="button" class="btn btn-link btn-xs" data-neu-stand style="padding: 0"
                    title="Veränderung erfassen: der bisherige Stand endet am Vortag"><span class="fas fa-forward fa-sm"></span> Neuer Stand</button>` : ''}
                ${z.verlauf.length ? `<button type="button" class="btn btn-link btn-xs" data-verlauf style="padding: 0; display: block">
                    <span class="fas fa-history fa-sm"></span> Verlauf (${z.verlauf.length})</button>` : ''}`;
            const verlauf = z => this.offen[z.merkmal] ? z.verlauf.map(v => `<div class="bt-alt small text-muted" data-alt="${esc(v.id)}">
                ${v.gueltigAb ? datum(v.gueltigAb) : '…'} – ${v.gueltigBis ? datum(v.gueltigBis) : 'offen'}: ${text(v.istStand)}</div>`).join('') : '';
            const legende = `<div class="small text-muted">${this.zeilen.filter(z => z.id).length} von ${this.zeilen.length} erfasst · Quelle: P Person,
                D Dokument, Dr Dritte, B eigene Beobachtung · Status: ✓ bestätigt, ? offen</div>`;

            return {bearbeiten, inhalt, menue, beteiligte, quelleStatus, verlauf, legende};
        }

        zeigeTabelle(zeilen) {
            const {inhalt, menue, beteiligte, quelleStatus, legende} = this.teile();

            this.$el.find('.bt-merk').html(`<table class="table table-condensed table-hover">
                <colgroup><col style="width: 22%"><col><col style="width: 24%"><col style="width: 14%"></colgroup>
                <thead><tr><th>Merkmal</th><th>Ist-Stand · Ressourcen · Wunsch · Ziel</th><th>Beteiligte · Vorgänge</th>
                    <th>Quelle · Status</th></tr></thead>
                <tbody>${zeilen.map((z, i) => `<tr data-zeile="${i}" class="${z.id ? '' : 'bt-leer'}"
                    title="${z.id ? 'Öffnen' : (this.darf ? 'Erfassen' : '')}">
                    <td>${menue(z)}${esc(z.merkmal)}</td><td>${inhalt(z)}</td><td>${beteiligte(z)}</td><td class="bt-qs">${quelleStatus(z)}</td>
                </tr>${this.offen[z.merkmal] ? z.verlauf.map(v => `<tr data-zeile="${i}" data-alt="${esc(v.id)}" class="bt-alt">
                    <td class="small text-muted">${v.gueltigAb ? datum(v.gueltigAb) : '…'} – ${v.gueltigBis ? datum(v.gueltigBis) : 'offen'}</td>
                    <td colspan="3" class="small text-muted">${text(v.istStand)}</td></tr>`).join('') : ''}`).join('')}</tbody></table>${legende}`);
        }

        /**
         * Themenkarten (ADR 0013): je Zeile eine Karte – oben die Felder der Person (direkt bearbeitbar, Stift beim
         * Überfahren), darunter die Listen der Angaben (Klick öffnet, „+“ legt an), dann die Einschätzung; rechts
         * Beteiligte, Vorgang, Aufgaben, Quelle/Status, Neuer Stand, Verlauf.
         */
        zeigeKarten(zeilen) {
            const {bearbeiten, inhalt, menue, beteiligte, quelleStatus, verlauf, legende} = this.teile();
            const arten = this.getMetadata().get(['app', 'betreuungAngaben', 'arten']) || {};
            const darfAngabe = this.getAcl().check('BetreuungAngabe', 'create');
            const feldLabel = f => this.translate(f, 'fields', 'Betreuter');
            const angabe = a => `<li data-angabe="${esc(a.id)}" title="Öffnen">
                ${a.code ? `<strong>${esc(a.code)}</strong> ` : ''}${esc(a.art === 'diagnose' ? a.name : a.anzeige)}
                ${a.notfall ? '<span class="label label-danger" style="font-size: 10px">Notfall</span>' : ''}
                <span class="small text-muted">${[a.seit ? 'seit ' + datum(a.seit) : '', a.kontakt].filter(Boolean).map(esc).join(' · ')}</span>
                ${a.nachweis ? `<a href="#Document/view/${esc(a.nachweis.id)}" title="${esc(a.nachweis.name)}"><span class="fas fa-paperclip fa-sm"></span></a>` : ''}</li>`;
            const listen = z => Object.entries(z.angaben || {}).map(([art, liste]) => `<div class="bt-liste">
                <div class="bt-abschnitt-titel">${esc(arten[art]?.label || art)}
                    ${darfAngabe ? `<a role="button" data-angabe-neu="${esc(art)}" title="${esc(arten[art]?.einzeln || art)} hinzufügen"
                        style="margin-left: 4px"><span class="fas fa-plus fa-sm"></span></a>` : ''}</div>
                ${liste.length ? `<ul>${liste.map(angabe).join('')}</ul>` : '<div class="small text-muted">keine</div>'}</div>`).join('');
            const felder = (z, i) => z.felder.length ? `<div class="bt-felder">${z.felder.map(f => `<div class="cell bt-feld" data-name="${esc(f)}">
                <label class="control-label small">${esc(feldLabel(f))}</label>
                <div class="field" data-zeile="${i}" data-name="${esc(f)}"></div></div>`).join('')}</div>` : '';
            // Ziele der Zeile (ADR 0014): Stand als Zeichen, bis wann, Wunsch der Person, Aufgaben (erledigt)
            const STAND = {'offen': 'far fa-circle', 'in Arbeit': 'fas fa-adjust', 'erreicht': 'fas fa-check-circle text-success',
                'teilweise erreicht': 'fas fa-check-circle text-warning', 'nicht erreicht': 'fas fa-times-circle text-danger', 'aufgegeben': 'fas fa-ban text-muted'};
            const darfZiel = this.getAcl().check('BetreuungZiel', 'create');
            const ziele = z => `<div class="bt-liste">
                <div class="bt-abschnitt-titel">Ziele${darfZiel ? ` <a role="button" data-ziel-neu title="Ziel hinzufügen"
                    style="margin-left: 4px"><span class="fas fa-plus fa-sm"></span></a>` : ''}</div>
                ${(z.ziele || []).length ? `<ul>${z.ziele.map(g => `<li data-ziel="${esc(g.id)}" title="${esc(g.stand)} – öffnen">
                    <span class="${STAND[g.stand] || 'far fa-circle'} fa-sm"></span> ${esc(g.name)}
                    <span class="small text-muted">${[g.zielDatum ? 'bis ' + datum(g.zielDatum) : '', g.stand,
                        g.aufgaben ? `${g.aufgaben} Aufgabe${g.aufgaben > 1 ? 'n' : ''}${g.erledigt ? ` (${g.erledigt} erledigt)` : ''}` : '']
                        .filter(Boolean).map(esc).join(' · ')}</span>
                    ${g.wunsch ? `<div class="small text-muted" style="margin-left: 18px">Wunsch: „${esc(g.wunsch)}“</div>` : ''}</li>`).join('')}</ul>`
                    : '<div class="small text-muted">keine</div>'}</div>`;
            const einschaetzung = z => z.id ? `<div class="bt-einsch" data-oeffnen title="Einschätzung öffnen">${inhalt(z)}</div>`
                : (this.darf ? `<a role="button" class="small" data-oeffnen><span class="fas fa-pen fa-sm"></span> Einschätzung erfassen</a>` : '');

            this.$el.find('.bt-merk').html(`<div class="bt-karten">${zeilen.map((z, i) => `<div class="bt-karte${z.id ? '' : ' bt-leer'}" data-zeile="${i}">
                <div class="bt-karte-kopf">${menue(z)}<a role="button" data-oeffnen class="bt-karte-titel">${esc(z.merkmal)}</a>
                    <span class="small text-muted bt-qs">${z.id ? quelleStatus(z) : ''}</span></div>
                <div class="bt-karte-rumpf"><div class="bt-karte-haupt">${felder(z, i)}${listen(z)}${ziele(z)}${einschaetzung(z)}${verlauf(z)}</div>
                    <div class="bt-karte-seite">${beteiligte(z)}</div></div></div>`).join('')}</div>${legende}`);

            // Felder der Person als EspoCRM-Feldansichten: direkt bearbeitbar wie im Formular
            zeilen.forEach((z, i) => z.felder.forEach(f => {
                const defs = this.getMetadata().get(['entityDefs', 'Betreuter', 'fields', f]) || {};

                this.createView(`feld-${i}-${f}`, defs.view || this.getFieldManager().getViewName(defs.type), {
                    model: this.model, name: f, mode: 'detail', inlineEditDisabled: !bearbeiten,
                    selector: `.field[data-zeile="${i}"][data-name="${f}"]`,
                }, v => v.render());
            }));
        }

        async zielNeu(z) {
            const v = (z.vorgaenge || []).find(c => c.status !== 'Abgeschlossen');

            await new RecordModal().showCreate(this, {
                entityType: 'BetreuungZiel',
                attributes: {betreuterId: this.model.id, betreuterName: this.model.get('name'), bereich: this.bereich,
                    merkmal: z.merkmal, stand: 'offen', wunsch: z.wunsch || null, ...(v ? {vorgangId: v.id, vorgangName: v.name} : {})},
                afterSave: () => this.laden(),
            });
        }

        async angabeNeu(art) {
            await new RecordModal().showCreate(this, {
                entityType: 'BetreuungAngabe',
                attributes: {art, betreuterId: this.model.id, betreuterName: this.model.get('name')},
                afterSave: () => this.laden(),
            });
        }
    };
});
