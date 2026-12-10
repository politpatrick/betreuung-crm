/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Formular des Posteingangs für ein Dokument: Vorschläge (Person, Absender, Datum, Fristen), Auswahl und neue
 * Einträge, Ansprechpartner/in, Vorgang (Vorschlag ★, neu, vorhanden), Frist, Zuordnen. Die Methoden gehören zur
 * Posteingang-Seite (dort per Mixin eingebunden) und nutzen deren Zustand (persons, options, currentId, $form).
 */
define('betreuung:views/posteingang/formular', ['betreuung:suchauswahl', 'betreuung:views/posteingang/hilfen'], function (Suche, Hilfen) {

    const {esc, fmtDate} = Hilfen;

    return class {

        renderForm(r) {
            const doc = r.document;
            const suggestedIds = r.betreute.map(p => p.id);
            const preselect = suggestedIds.length === 1 ? suggestedIds[0] : '';

            // Suggested persons first, then everyone else.
            const persons = [
                ...this.persons.filter(p => suggestedIds.includes(p.id)),
                ...r.betreute.filter(p => !this.persons.some(x => x.id === p.id)),
                ...this.persons.filter(p => !suggestedIds.includes(p.id)),
            ];

            const personOptions = persons.map(p =>
                `<option value="${esc(p.id)}" ${p.id === preselect ? 'selected' : ''}>` +
                `${suggestedIds.includes(p.id) ? '★ ' : ''}${esc(p.name)}` +
                `${p.aktenzeichen ? ' – ' + esc(p.aktenzeichen) : ''}</option>`).join('');

            const select = (name, art, list, value) => `<div class="input-group">
                    <select class="form-control input-sm" name="${name}">${this.optionsHtml(list, value)}</select>
                    <span class="input-group-btn"><button type="button" class="btn btn-default btn-sm"
                        data-name="newOption" data-art="${art}"
                        title="${art === 'correspondent' ? 'Neu im Adressbuch anlegen' : 'Neu in paperless anlegen'}">
                        <span class="fas fa-plus"></span></button></span>
                </div>
                <div class="input-group bt-new-option hidden" data-art="${art}">
                    ${art === 'correspondent' ? `<span class="input-group-btn" style="width:1%">
                        <select class="form-control input-sm" data-name="typ" style="width:auto">
                            <option value="Account">Institution</option><option value="Contact">Kontakt</option></select></span>` : ''}
                    <input class="form-control input-sm" placeholder="Name" maxlength="128">
                    <span class="input-group-btn"><button type="button" class="btn btn-default btn-sm"
                        data-name="createOption">Anlegen</button></span>
                </div>`;

            this.auswahl = this.auswahl || {
                vorgangsart: this.getMetadata().get(['entityDefs', 'Case', 'fields', 'vorgangsart', 'options']) || [],
                fristart: this.getMetadata().get(['entityDefs', 'Task', 'fields', 'fristart', 'options']) || [],
            };

            // Auswahlfeld mit „+“: neuer Wert gilt danach für alle im Büro.
            const auswahl = (feld, placeholder, title) => `<div class="input-group">
                    <select class="form-control input-sm" name="${feld}" title="${title}">
                        ${this.auswahlHtml(feld, '', placeholder)}</select>
                    <span class="input-group-btn"><button type="button" class="btn btn-default btn-sm"
                        data-name="newAuswahl" data-feld="${feld}" title="Neue ${title} für alle anlegen">
                        <span class="fas fa-plus"></span></button></span>
                </div>
                <div class="input-group bt-new-auswahl hidden" data-feld="${feld}" data-placeholder="${placeholder}"
                    style="margin-top:4px">
                    <input class="form-control input-sm" placeholder="Neue ${title}" maxlength="100">
                    <span class="input-group-btn"><button type="button" class="btn btn-default btn-sm"
                        data-name="createAuswahl">Anlegen</button></span>
                </div>`;

            // Fristvorschläge vom Server: Bekanntgabe am 4. Tag + 1 Monat, Wochenende/Feiertag beachtet.
            const vorschlaege = r.fristVorschlaege || [];
            const standard = vorschlaege.find(v => v.datum === r.dokumentDatum) || vorschlaege[vorschlaege.length - 1];
            const dateChips = vorschlaege.map(v => `<span class="bt-chip" data-frist="${v.fristende}"
                    title="Bekanntgabe ${fmtDate(v.bekanntgabe)} (4. Tag) + 1 Monat${v.verschoben ? ', verschoben wegen ' + esc(v.verschoben) : ''}"
                    >${fmtDate(v.datum)} → ${fmtDate(v.fristende)}</span>`).join('');

            this.$form.find('.panel-body').html(`
                <div class="form-group">
                    <label>Betreute Person</label>
                    <select class="form-control" name="betreuterId" required>
                        <option value="">${suggestedIds.length ? 'Bitte wählen (★ = Vorschlag)' : 'Bitte wählen …'}</option>
                        ${personOptions}
                    </select>
                    ${!suggestedIds.length ? '<div class="bt-hint">paperless hat keine Person erkannt.</div>' : ''}
                </div>
                <div class="row">
                    <div class="form-group col-sm-6"><label>Absender</label>
                        ${select('correspondentId', 'correspondent', this.options.correspondents, r.correspondentId)}
                        ${r.absenderQuelle ? `<div class="bt-hint">${r.absenderQuelle === 'text'
                            ? 'Aus dem Briefkopf erkannt.' : 'Vorschlag von paperless, bitte prüfen.'}</div>` : ''}</div>
                    <div class="form-group col-sm-6"><label>Dokumenttyp</label>
                        ${select('documentTypeId', 'documentType', this.options.documentTypes, r.documentTypeId)}</div>
                </div>
                <div class="form-group bt-ansprechpartner hidden">
                    <label>Ansprechpartner/in <span class="bt-hint">(optional, wer bei der Institution zuständig ist)</span></label>
                    <div class="input-group">
                        <select class="form-control input-sm" name="ansprechpartnerId"><option value="">–</option></select>
                        <span class="input-group-btn"><button type="button" class="btn btn-default btn-sm"
                            data-name="newAnsprechpartner" title="Neuen Ansprechpartner bei dieser Institution anlegen">
                            <span class="fas fa-plus"></span></button></span>
                    </div>
                    <div class="input-group bt-new-ansprechpartner hidden" style="margin-top:4px">
                        <input class="form-control input-sm" placeholder="Vor- und Nachname" maxlength="128">
                        <span class="input-group-btn"><button type="button" class="btn btn-default btn-sm"
                            data-name="createAnsprechpartner">Anlegen</button></span>
                    </div>
                </div>
                <div class="form-group">
                    <label>Empfänger</label>
                    <select class="form-control input-sm" name="empfaenger">
                        <optgroup label="Üblich">
                            <option value="ich">an mich (Betreuer/in)</option>
                            <option value="betreuter">an die betreute Person</option>
                        </optgroup>
                        ${this.optionsHtml(this.options.correspondents, null, false)}
                    </select>
                </div>
                <div class="form-group">
                    <label>Dokumentdatum</label>
                    <input type="date" class="form-control input-sm" name="created" value="${esc(r.dokumentDatum || '')}">
                    <div class="bt-hint">${r.datumErkannt ? 'Aus dem Text des Schreibens erkannt. Bitte prüfen.'
                        : 'Kein Datum im Text erkannt, Vorschlag von paperless.'}</div>
                </div>
                <div class="form-group">
                    <div class="bt-label-row"><label>Titel</label>
                        <a role="button" class="bt-hint" data-name="titleSuggest">Vorschlag übernehmen</a></div>
                    <input class="form-control input-sm" name="title" value="${esc(doc.title)}" maxlength="128">
                </div>
                <div class="form-group">
                    <label>Vorgang</label>
                    <div class="bt-radio">
                        <label><input type="radio" name="vorgangMode" value="none" checked> keiner</label>
                        <label><input type="radio" name="vorgangMode" value="new"> neu</label>
                        <label><input type="radio" name="vorgangMode" value="existing"> bestehender</label>
                    </div>
                    <div class="bt-sub bt-vorgang-new hidden">
                        <input class="form-control input-sm" name="vorgangName"
                            placeholder="Angelegenheit, z. B. Haftpflichtversicherung" maxlength="255">
                        <div style="margin-top:6px">${auswahl('vorgangsart', '– Vorgangsart –', 'Vorgangsart')}</div>
                    </div>
                    <div class="bt-sub bt-vorgang-existing hidden">
                        <div class="bt-hint bt-vorschlag hidden" style="margin-bottom:4px"></div>
                        <select class="form-control input-sm" name="vorgangId"><option value="">Erst Person wählen</option></select>
                    </div>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="taskEnabled"> Aufgabe anlegen</label>
                    <div class="bt-sub bt-task hidden">
                        <input class="form-control input-sm" name="taskName" placeholder="z. B. Widerspruch einlegen">
                        <input type="date" class="form-control input-sm" name="taskDate" style="margin-top:6px"
                            value="${standard ? standard.fristende : ''}">
                        <div style="margin-top:6px">${auswahl('fristart', '– Aufgabenart –', 'Aufgabenart')}</div>
                        ${dateChips ? `<div class="bt-hint" style="margin-top:4px">Widerspruchsfrist bei Datum im Schreiben: ${dateChips}</div>` : ''}
                        <div class="bt-hint bt-auto-frist hidden" style="margin-top:6px"></div>
                        <div class="bt-hint text-warning bt-frist-abweichung hidden" style="margin-top:6px"></div>
                    </div>
                </div>
                <div class="bt-buttons">
                    <button type="submit" class="btn btn-primary" data-name="assign">
                        Zuordnen &amp; weiter</button>
                    <button type="button" class="btn btn-default" data-name="skip">Überspringen</button>
                </div>
                <div class="bt-hint" style="margin-top:4px">Tastatur: Strg/Cmd + Enter = zuordnen</div>
                ${r.excerpt ? `<hr><div class="bt-hint">Erkannter Text</div><div class="bt-excerpt">${esc(r.excerpt)}</div>` : ''}
                <div class="bt-hint" style="margin-top:6px"><a href="${esc(r.paperlessUrl)}/documents/${doc.id}/details"
                    target="_blank" rel="noopener">In paperless öffnen</a> · ${esc(doc.original_file_name || '')}</div>
            `);

            const $f = this.$form;
            $f.find('[name="fristart"]').val('Widerspruchsfrist');
            this.formDoc = r;
            this.touched = {title: false, taskDate: false, vorgang: false};
            this.vorschlag = null;
            this.vorgangPrefix = '';

            if (r.autoFrist) {
                // Beim Einlesen berechnete Frist übernehmen: prüfen, ggf. korrigieren, bestätigen.
                $f.find('[name="taskEnabled"]').prop('checked', true);
                $f.find('.bt-task').removeClass('hidden');
                $f.find('[name="taskName"]').val(r.autoFrist.name);
                $f.find('[name="taskDate"]').val(r.autoFrist.dateEndDate);
                $f.find('[name="fristart"]').val(r.autoFrist.fristart || 'Widerspruchsfrist');
                $f.find('.bt-auto-frist').removeClass('hidden').html(
                    '<span class="far fa-clock"></span> <strong>Beim Einlesen automatisch berechnet</strong> ' +
                    '(Bekanntgabe am 4. Tag + 1 Monat). Bitte prüfen. Häkchen entfernen = keine Frist, ' +
                    'die automatische Aufgabe wird dann abgebrochen.');
            }

            $f.find('[name="vorgangMode"]').on('change', () => {
                this.touched.vorgang = true;
                this.toggleVorgang();
                this.applySuggestions();
            });
            $f.find('[name="vorgangName"], [name="vorgangId"]').on('input change', () => this.applySuggestions());
            $f.find('[name="betreuterId"]').on('change', () => {
                this.toggleVorgang();
                this.vorgangVorschlagen();
            });
            $f.find('[name="correspondentId"]').on('change', () => {
                this.ladeAnsprechpartner();
                this.vorgangVorschlagen();
            });
            $f.find('[name="ansprechpartnerId"]').on('change', () => this.vorgangVorschlagen());
            $f.find('[name="vorgangId"]').on('change', () => this.touched.vorgang = true);
            $f.find('[data-name="newAnsprechpartner"]').on('click', () => {
                $f.find('.bt-new-ansprechpartner').toggleClass('hidden').find('input').trigger('focus');
            });
            $f.find('[data-name="createAnsprechpartner"]').on('click', () => this.neuerAnsprechpartner());
            $f.find('.bt-new-ansprechpartner input').on('keydown', e => {
                if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey) {
                    e.preventDefault();
                    this.neuerAnsprechpartner();
                }
            });
            $f.find('[name="taskEnabled"]').on('change', e => {
                $f.find('.bt-task').toggleClass('hidden', !e.currentTarget.checked);
            });
            $f.find('.bt-task').on('click', '.bt-chip', e => {
                $f.find('[name="taskDate"]').val(e.currentTarget.dataset.frist);
                this.touched.taskDate = true;
            });
            $f.find('[data-name="skip"]').on('click', () => this.next());

            // Manuell geänderte Felder werden nicht mehr vom Vorschlag überschrieben.
            ['title', 'taskDate'].forEach(n =>
                $f.find(`[name="${n}"]`).on('input', () => this.touched[n] = true));

            $f.find('[name="correspondentId"], [name="documentTypeId"]')
                .on('change', () => this.applySuggestions());
            $f.find('[name="created"]').on('change', () => {
                this.applySuggestions();
                this.updateFrist();
            });
            // Fokus per Tab markiert sonst den ganzen Text, und Tippen löscht den Absender.
            $f.find('[name="vorgangName"]').on('focus', e => {
                const el = e.currentTarget;
                setTimeout(() => el.setSelectionRange(el.value.length, el.value.length));
            });
            $f.find('[data-name="titleSuggest"]').on('click', () => {
                this.touched.title = false;
                this.applySuggestions();
            });

            $f.find('[data-name="newOption"]').on('click', e => {
                const $box = $f.find(`.bt-new-option[data-art="${e.currentTarget.dataset.art}"]`);
                $box.toggleClass('hidden');
                $box.find('input').trigger('focus');
            });
            $f.find('.bt-new-option input').on('keydown', e => {
                if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey) {
                    e.preventDefault();
                    this.createOption($(e.currentTarget).closest('.bt-new-option'));
                }
            });
            $f.find('[data-name="createOption"]').on('click', e => {
                this.createOption($(e.currentTarget).closest('.bt-new-option'));
            });

            $f.find('[data-name="newAuswahl"]').on('click', e => {
                $f.find(`.bt-new-auswahl[data-feld="${e.currentTarget.dataset.feld}"]`)
                    .toggleClass('hidden').find('input').trigger('focus');
            });
            $f.find('.bt-new-auswahl input').on('keydown', e => {
                if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey) {
                    e.preventDefault();
                    this.createAuswahl($(e.currentTarget).closest('.bt-new-auswahl'));
                }
            });
            $f.find('[data-name="createAuswahl"]').on('click', e => {
                this.createAuswahl($(e.currentTarget).closest('.bt-new-auswahl'));
            });

            this.applySuggestions();
            this.showFristAbweichung(standard);
            this.ladeAnsprechpartner();
            this.vorgangVorschlagen();

            // Auswahlfelder mit Textsuche
            ['betreuterId', 'correspondentId', 'documentTypeId', 'ansprechpartnerId', 'empfaenger', 'vorgangId', 'vorgangsart', 'fristart']
                .forEach(n => this.suchbar($f.find(`select[name="${n}"]`)));

            Suche.focus($f.find('[name="betreuterId"]').get(0));
        }

        /**
         * Auswahlfeld als Suchfeld (Text eingeben, Treffer wählen) einrichten bzw. mit neuen Optionen neu aufbauen.
         * Die Suche muss vor dem Ändern der Optionen entfernt werden, sonst stellt sie die alten wieder her.
         */
        suchbar($sel, html = null, value = undefined) {
            const el = $sel.get(0);

            if (!el) {
                return;
            }

            Suche.destroy(el);

            if (html !== null) {
                $sel.html(html);
            }

            if (value !== undefined) {
                $sel.val(value);
            }

            Suche.init(el);
        }

        optionsHtml(list, value, leer = true) {
            const option = o => `<option value="${esc(o.id)}" ${o.id === value ? 'selected' : ''}>${esc(o.name)}` +
                `${o.zusatz ? ' · ' + esc(o.zusatz) : ''}</option>`;
            const gruppen = [...new Set(list.map(o => o.gruppe).filter(Boolean))];

            // Adressbuch: nach Institutionen und Kontakten gruppiert
            return (leer ? '<option value="">–</option>' : '') + (gruppen.length
                ? gruppen.map(g => `<optgroup label="${esc(g)}">${list.filter(o => o.gruppe === g).map(option).join('')}</optgroup>`).join('')
                : list.map(option).join(''));
        }

        auswahlHtml(feld, value, placeholder) {
            return `<option value="">${esc(placeholder)}</option>` + this.auswahl[feld].filter(v => v !== '').map(v =>
                `<option ${v === value ? 'selected' : ''}>${esc(v)}</option>`).join('');
        }

        createAuswahl($box) {
            const feld = $box.data('feld');
            const name = $box.find('input').val().trim();

            if (!name) {
                $box.find('input').trigger('focus');

                return;
            }

            Espo.Ui.notify('Lege an …');

            Espo.Ajax.postRequest('Betreuung/auswahlwert', {scope: {vorgangsart: 'Case', fristart: 'Task'}[feld], feld: feld, name: name}).then(r => {
                Espo.Ui.notify(false);
                this.auswahl[feld] = r.options;
                // Bei schon vorhandenem Wert (andere Schreibweise) den vorhandenen wählen.
                const value = r.options.find(v => v.toLowerCase() === name.toLowerCase()) || name;

                this.suchbar(this.$form.find(`select[name="${feld}"]`), this.auswahlHtml(feld, value, $box.data('placeholder')));
                $box.addClass('hidden').find('input').val('');
            }).catch(xhr => this.handleError(xhr));
        }

        /**
         * Titel des Schriftstücks aus Dokumenttyp, Absender, Angelegenheit und Datum vorschlagen, solange er
         * nicht von Hand geändert wurde. Der neue Vorgang beginnt mit „Absender – “, dahinter die Angelegenheit.
         */
        applySuggestions() {
            const $f = this.$form;
            const text = n => {
                const $o = $f.find(`[name="${n}"] option:selected`);
                // Absender ohne Zusatz (Ort bei gleichen Namen)
                const eintrag = n === 'correspondentId' && this.options.correspondents.find(c => c.id === $o.val());

                return $o.val() ? (eintrag ? eintrag.name : $o.text().trim()) : '';
            };
            const datum = $f.find('[name="created"]').val();
            const absender = text('correspondentId');
            const $name = $f.find('[name="vorgangName"]');
            const prefix = absender ? `${absender} – ` : '';
            const current = $name.val();

            // Nur den Absender-Teil austauschen, den Freitext dahinter behalten.
            if (current.startsWith(this.vorgangPrefix)) {
                const value = (prefix + current.substring(this.vorgangPrefix.length)).substring(0, 255);

                if (value !== current) {
                    $name.val(value); // nur bei Änderung, sonst springt beim Tippen der Cursor
                }

                this.vorgangPrefix = prefix;
            }

            if (this.touched.title) {
                return;
            }

            // Angelegenheit: Freitext des neuen bzw. Name des bestehenden Vorgangs, ohne den Absender davor.
            const mode = $f.find('[name="vorgangMode"]:checked').val();
            let angelegenheit = mode === 'new' ? $name.val()
                : mode === 'existing' ? ((this.vorgangNamen || {})[$f.find('[name="vorgangId"]').val()] || '') : '';

            if (absender && angelegenheit.startsWith(absender)) {
                angelegenheit = angelegenheit.substring(absender.length);
            }

            angelegenheit = angelegenheit.replace(/^\s*[–-]\s*/, '').trim();

            const kopf = [text('documentTypeId'), absender].filter(Boolean).join(' ');
            const titel = [kopf, angelegenheit].filter(Boolean).join(' – ');

            if (titel) {
                $f.find('[name="title"]').val((titel + (datum ? ' vom ' + fmtDate(datum) : '')).substring(0, 128));
            }
        }

        /**
         * Dokumentdatum geändert: Widerspruchsfrist dazu neu berechnen (gleiche Regeln wie der Server).
         */
        updateFrist() {
            const id = this.currentId;
            const datum = this.$form.find('[name="created"]').val();

            if (!datum) {
                return;
            }

            Espo.Ajax.getRequest('Betreuung/widerspruchsfrist', {datum: datum}).then(f => {
                if (this.currentId !== id) {
                    return;
                }

                if (!this.formDoc.autoFrist && !this.touched.taskDate) {
                    this.$form.find('[name="taskDate"]').val(f.fristende);
                }

                this.showFristAbweichung(f);
            }).catch(xhr => this.handleError(xhr));
        }

        /**
         * Die beim Einlesen angelegte Frist beruht auf dem paperless-Datum. Weicht das Dokumentdatum ab,
         * wird das angezeigt; übernommen wird erst per Klick.
         */
        showFristAbweichung(f) {
            const auto = this.formDoc.autoFrist;
            const $hint = this.$form.find('.bt-frist-abweichung');

            if (!auto || !f || f.fristende === auto.dateEndDate) {
                $hint.addClass('hidden');

                return;
            }

            $hint.removeClass('hidden').html(
                `<span class="fas fa-exclamation-triangle"></span> Zum Dokumentdatum ${fmtDate(f.datum)} ergibt sich ` +
                `als Fristende <span class="bt-chip" data-frist="${f.fristende}">${fmtDate(f.fristende)}</span> ` +
                `(automatisch berechnet: ${fmtDate(auto.dateEndDate)}).`);
        }

        createOption($box) {
            const art = $box.data('art');
            const name = $box.find('input').val().trim();
            const field = art === 'correspondent' ? 'correspondentId' : 'documentTypeId';
            const listName = art === 'correspondent' ? 'correspondents' : 'documentTypes';

            if (!name) {
                $box.find('input').trigger('focus');

                return;
            }

            const id = this.currentId;
            Espo.Ui.notify('Lege an …');

            const typ = $box.find('[data-name="typ"]').val() || 'Account';

            Espo.Ajax.postRequest('Betreuung/paperless/optionen', {art: art, name: name, typ: typ}).then(o => {
                Espo.Ui.notify(false);
                const list = this.options[listName];

                if (!list.some(x => x.id === o.id)) {
                    list.push(o);
                    list.sort((a, b) => (a.gruppe || '').localeCompare(b.gruppe || '') || a.name.localeCompare(b.name, 'de'));
                }

                if (this.currentId !== id) {
                    return;
                }

                this.suchbar(this.$form.find(`select[name="${field}"]`), this.optionsHtml(list, o.id));
                $box.addClass('hidden').find('input').val('');
                this.applySuggestions();
            }).catch(xhr => this.handleError(xhr));
        }

        /**
         * Ansprechpartner der gewählten Institution laden (bei Privatpersonen entfällt das Feld).
         */
        ladeAnsprechpartner(auswahl = null) {
            const $f = this.$form;
            const [typ, id] = ($f.find('[name="correspondentId"]').val() || '').split(':');
            const $box = $f.find('.bt-ansprechpartner');
            const $sel = $f.find('[name="ansprechpartnerId"]');

            if (typ !== 'Account') {
                $box.addClass('hidden');
                this.suchbar($sel, '<option value="">–</option>');

                return;
            }

            $box.removeClass('hidden');
            const docId = this.currentId;

            Espo.Ajax.getRequest(`Account/${id}/contacts`, {select: 'id,name', orderBy: 'lastName', order: 'asc', maxSize: 200})
                .then(r => {
                    if (this.currentId !== docId) {
                        return;
                    }

                    this.suchbar($sel, '<option value="">–</option>' + r.list.map(c =>
                        `<option value="${esc(c.id)}" ${c.id === auswahl ? 'selected' : ''}>${esc(c.name)}</option>`).join(''));
                })
                .catch(xhr => this.handleError(xhr));
        }

        neuerAnsprechpartner() {
            const $f = this.$form;
            const $box = $f.find('.bt-new-ansprechpartner');
            const name = $box.find('input').val().trim();
            const [typ, accountId] = ($f.find('[name="correspondentId"]').val() || '').split(':');

            if (!name || typ !== 'Account') {
                $box.find('input').trigger('focus');

                return;
            }

            Espo.Ajax.postRequest('Betreuung/paperless/optionen', {art: 'ansprechpartner', name: name, accountId: accountId})
                .then(k => {
                    $box.addClass('hidden').find('input').val('');
                    this.ladeAnsprechpartner(k.id);
                })
                .catch(xhr => this.handleError(xhr));
        }

        /**
         * Vorgang vorschlagen (zuletzt Post von diesem Absender, Vorgang der Institution, Vorgang des
         * Ansprechpartners) – nur solange die Vorgang-Auswahl nicht von Hand geändert wurde.
         */
        vorgangVorschlagen() {
            const $f = this.$form;
            const betreuterId = $f.find('[name="betreuterId"]').val();
            const absender = $f.find('[name="correspondentId"]').val();
            const docId = this.currentId;

            if (!betreuterId || !absender || this.touched.vorgang) {
                return;
            }

            Espo.Ajax.getRequest('Betreuung/vorgangVorschlag', {
                betreuterId: betreuterId,
                absender: absender,
                ansprechpartnerId: $f.find('[name="ansprechpartnerId"]').val() || '',
            }).then(r => {
                if (this.currentId !== docId || this.touched.vorgang) {
                    return;
                }

                this.vorschlag = r.vorschlag;

                if (!r.vorschlag) {
                    $f.find('.bt-vorschlag').addClass('hidden');

                    return;
                }

                $f.find('[name="vorgangMode"][value="existing"]').prop('checked', true);
                $f.find('.bt-vorschlag').removeClass('hidden')
                    .html(`★ Vorschlag: <strong>${esc(r.vorschlag.name)}</strong> (${esc(r.vorschlag.grund)})`);
                this.toggleVorgang();
            }).catch(xhr => this.handleError(xhr));
        }

        toggleVorgang() {
            const $f = this.$form;
            const mode = $f.find('[name="vorgangMode"]:checked').val();
            const betreuterId = $f.find('[name="betreuterId"]').val();

            $f.find('.bt-vorgang-new').toggleClass('hidden', mode !== 'new');
            $f.find('.bt-vorgang-existing').toggleClass('hidden', mode !== 'existing');

            if (mode !== 'existing') {
                return;
            }

            const $sel = $f.find('[name="vorgangId"]');

            if (!betreuterId) {
                this.suchbar($sel, '<option value="">Erst Person wählen</option>');

                return;
            }

            this.suchbar($sel, '<option value="">Lade …</option>');

            Espo.Ajax.getRequest(`Betreuter/${betreuterId}/vorgaenge`, {
                select: 'id,name,status,vorgangsart', orderBy: 'name', order: 'asc', maxSize: 200,
            }).then(r => {
                // Vorschlag vorauswählen und mit ★ kennzeichnen
                const stern = this.vorschlag && !this.touched.vorgang && r.list.some(c => c.id === this.vorschlag.id)
                    ? this.vorschlag.id : null;
                const option = c => `<option value="${esc(c.id)}" data-name="${esc(c.name)}">${c.id === stern ? '★ ' : ''}${esc(c.name)}` +
                    `${c.vorgangsart ? ' (' + esc(c.vorgangsart) + ')' : ''}</option>`;
                const geschlossen = c => c.status === 'Abgeschlossen';
                // Namen ohne ★/Vorgangsart für den Titelvorschlag (die Suche behält nur den gewählten Eintrag)
                this.vorgangNamen = Object.fromEntries(r.list.map(c => [c.id, c.name]));
                const offen = r.list.filter(c => !geschlossen(c));
                const zu = r.list.filter(geschlossen);

                // Offene zuerst; abgeschlossene bleiben wählbar, falls zu einer Angelegenheit noch Post kommt.
                this.suchbar($sel, !r.list.length ? '<option value="">Keine Vorgänge</option>'
                    : !zu.length ? offen.map(option).join('')
                    : `<optgroup label="Offen">${offen.map(option).join('')}</optgroup>` +
                        `<optgroup label="Abgeschlossen">${zu.map(option).join('')}</optgroup>`, stern ?? undefined);

                this.applySuggestions();
            }).catch(xhr => this.handleError(xhr));
        }

        assign() {
            if (this.busy || !this.currentId) {
                return;
            }

            const $f = this.$form;
            const val = n => $f.find(`[name="${n}"]`).val();
            const betreuterId = val('betreuterId');

            if (!betreuterId) {
                Espo.Ui.warning('Bitte eine betreute Person auswählen.');
                Suche.focus($f.find('[name="betreuterId"]').get(0));

                return;
            }

            const mode = $f.find('[name="vorgangMode"]:checked').val();
            const taskEnabled = $f.find('[name="taskEnabled"]').is(':checked');

            if (taskEnabled && !val('taskDate')) {
                Espo.Ui.warning('Bitte ein Fristdatum angeben.');

                return;
            }

            if (!val('correspondentId')) {
                Espo.Ui.warning('Bitte einen Absender aus dem Adressbuch wählen (oder mit + anlegen).');

                return;
            }

            if (mode === 'existing' && !val('vorgangId')) {
                Espo.Ui.warning('Bitte einen Vorgang auswählen.');

                return;
            }

            const payload = {
                betreuterId: betreuterId,
                title: val('title'),
                correspondentId: val('correspondentId') || null,
                empfaenger: val('empfaenger'),
                ansprechpartnerId: val('ansprechpartnerId') || null,
                documentTypeId: val('documentTypeId') ? parseInt(val('documentTypeId')) : null,
                created: val('created') || null,
                vorgang: {mode: mode, name: val('vorgangName').replace(/\s*–\s*$/, ''), vorgangsart: val('vorgangsart'), id: val('vorgangId')},
                task: {enabled: taskEnabled, name: val('taskName'), date: val('taskDate'), fristart: val('fristart')},
            };

            const id = this.currentId;
            this.busy = true;
            $f.find('button').prop('disabled', true);
            Espo.Ui.notify('Ordne zu …');

            Espo.Ajax.postRequest(`Betreuung/posteingang/${id}/zuordnen`, payload)
                .then(() => {
                    Espo.Ui.success('Zugeordnet');
                    this.next(true);
                })
                .catch(xhr => this.handleError(xhr))
                .finally(() => {
                    this.busy = false;
                    $f.find('button').prop('disabled', false);
                });
        }
    };
});
