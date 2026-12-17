/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Unterwegs (Plan 2c.12): fürs Handy beim Hausbesuch. Person suchen (ohne Suchbegriff: eigene Akten, längster Abstand
 * zum letzten Kontakt zuerst); zur Person Anschrift mit Google Maps/Apple Karten, Dokument scannen (Plan 27), Telefon zum Antippen, Notfallkontakte, Hausarzt und
 * Pflegedienst, Gesundheit, offene Aufgaben (abhaken); Kontakt erfassen (abgehaltener Termin) und Foto/Dokument mit der
 * Kamera als Dokument der Person ablegen.
 */
define('betreuung:views/unterwegs', ['view', 'betreuung:suchauswahl', 'betreuung:datum-eingabe', 'betreuung:karten'],
    function (View, Suche, Datum, Karten) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    /** „heute“, „gestern“, „vor 5 Tagen“ */
    const vorTagen = n => n === 0 ? 'heute' : n === 1 ? 'gestern' : `vor ${n} Tagen`;
    const tel = t => t ? `<a class="btn btn-default bt-uw-tel" href="tel:${esc(t.replace(/[^\d+]/g, ''))}"><span class="fas fa-phone"></span> ${esc(t)}</a>` : '';
    const ARTEN = ['Hausbesuch', 'Im Büro', 'Klinik/Heim', 'Video', 'Sonstiges'];
    // Ortszeit (toISOString wäre UTC – kurz nach Mitternacht sonst der Vortag)
    const zwei = n => String(n).padStart(2, '0');
    const heute = d => `${d.getFullYear()}-${zwei(d.getMonth() + 1)}-${zwei(d.getDate())}`;

    return class extends View {

        templateContent = `<div class="bt-uw"></div>
            <style>.bt-uw { max-width: 640px; margin: 0 auto; } .bt-uw h3 { margin: 6px 0 4px; } .bt-uw .bt-uw-block { margin: 14px 0; }
                .bt-uw .bt-uw-titel { font-size: 12px; text-transform: uppercase; opacity: .65; margin-bottom: 4px; }
                .bt-uw .list-group-item { padding: 12px 14px; } .bt-uw .btn-lg { width: 100%; margin-bottom: 8px; }
                .bt-uw .bt-uw-tel { margin: 2px 0; } .bt-uw input.form-control, .bt-uw select.form-control, .bt-uw textarea.form-control { font-size: 16px; }
                .bt-uw .bt-uw-alt { color: var(--state-danger-text); }
                .bt-uw .bt-uw-gross { font-size: 28px; font-weight: 700; letter-spacing: -0.022em; line-height: 1.1; margin: 10px 0 4px; }
                .bt-uw .list-group-item, .bt-uw .btn, .bt-uw [data-zurueck], .bt-uw .bt-uw-akte { min-height: 44px; }
                .bt-uw [data-zurueck], .bt-uw .bt-uw-akte { display: inline-flex; align-items: center; }
                .bt-uw .checkbox { margin: 0 !important; } .bt-uw .checkbox label { display: block; min-height: 44px; padding-top: 11px; padding-bottom: 11px; }
                .bt-uw .btn-sm { display: inline-flex; align-items: center; gap: 6px; }
                .bt-uw .bt-kurz { display: none; }
                @media (max-width: 767px) {
                    .bt-uw.bt-uw-person { padding-bottom: calc(84px + env(safe-area-inset-bottom)); }
                    .bt-uw .bt-uw-aktionen { position: fixed; left: 0; right: 0; bottom: 0; z-index: 20; display: grid;
                        grid-template-columns: repeat(4, 1fr); gap: 4px; padding: 6px 8px calc(6px + env(safe-area-inset-bottom));
                        background: var(--navbar-bg); -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px);
                        box-shadow: 0 -0.5px 0 var(--default-border-color); }
                    .bt-uw .bt-uw-aktionen > .btn { width: auto; margin: 0; padding: 6px 2px; display: flex; flex-direction: column;
                        align-items: center; justify-content: center; gap: 3px; font-size: 11px; line-height: 1.2; white-space: normal;
                        background: transparent; border: 0; box-shadow: none; color: var(--link-color); }
                    .bt-uw .bt-uw-aktionen > .btn .fas { font-size: 20px; color: inherit; }
                    .bt-uw .bt-uw-aktionen > .btn-primary { color: var(--link-color); }
                    .bt-uw .bt-uw-aktionen .bt-lang { display: none; } .bt-uw .bt-uw-aktionen .bt-kurz { display: inline; }
                }
                @media (max-width: 767px) and (prefers-reduced-transparency: reduce) {
                    .bt-uw .bt-uw-aktionen { background: var(--body-bg); -webkit-backdrop-filter: none; backdrop-filter: none; }
                }</style>`

        setup() {
            Datum.einrichten(this);
            this.id = this.options.id;
        }

        afterRender() {
            this.id ? this.ladePerson(this.id) : this.zeigeSuche('');
        }

        zeigeSuche(q) {
            const $b = this.$el.find('.bt-uw');

            $b.removeClass('bt-uw-person').html(`<h3 class="bt-uw-gross"><span class="fas fa-door-open"></span> Unterwegs</h3>
                <input class="form-control input-lg" name="q" placeholder="Name oder Aktenzeichen" value="${esc(q)}" autocomplete="off">
                <div class="small text-muted" style="margin: 6px 0">Ohne Suchbegriff: deine Akten, längster Abstand zum letzten Kontakt zuerst.</div>
                <div class="list-group bt-uw-liste"><div class="list-group-item text-muted">Lade …</div></div>`);
            let warte;
            $b.find('[name="q"]').on('input', e => {
                clearTimeout(warte);
                warte = setTimeout(() => this.suche(e.currentTarget.value), 250);
            });
            this.suche(q);
        }

        suche(q) {
            Espo.Ajax.getRequest('Betreuung/unterwegs/suche', {q}).then(r => {
                const $l = this.$el.find('.bt-uw-liste');

                $l.html(r.liste.map(p => `<a role="button" class="list-group-item" data-id="${esc(p.id)}">
                    <strong>${esc(p.name)}</strong> <span class="text-muted small">${esc([p.aktenzeichen, p.ort].filter(Boolean).join(' · '))}</span>
                    <div class="small ${p.tage === null || p.tage > 90 ? 'bt-uw-alt' : 'text-muted'}">${p.tage === null ? 'noch kein Kontakt erfasst'
                        : `letzter Kontakt ${vorTagen(p.tage)}`}</div></a>`).join('')
                    || '<div class="list-group-item text-muted">Keine Treffer.</div>');
                $l.find('[data-id]').on('click', e => this.ladePerson(e.currentTarget.dataset.id));
            });
        }

        ladePerson(id) {
            this.id = id;
            this.$el.find('.bt-uw').html('<span class="text-muted">Lade …</span>');
            Espo.Ajax.getRequest(`Betreuung/unterwegs/person/${id}`).then(p => this.zeigePerson(p));
        }

        zeigePerson(p) {
            const $b = this.$el.find('.bt-uw');
            const liste = (titel, eintraege) => eintraege.length ? `<div class="bt-uw-block"><div class="bt-uw-titel">${titel}</div>${eintraege.join('')}</div>` : '';
            const g = p.gesundheit;

            $b.addClass('bt-uw-person').html(`<a role="button" data-zurueck><span class="fas fa-chevron-left"></span>&nbsp;Suche</a>
                <h3 class="bt-uw-gross">${esc(p.name)}</h3><div class="text-muted small">${esc(p.aktenzeichen)}${p.letzterKontaktTage !== null
                    ? ` · letzter Kontakt ${datum(p.letzterKontakt)} (${vorTagen(p.letzterKontaktTage)})` : ' · noch kein Kontakt erfasst'}</div>
                <div class="bt-uw-block">${p.anschrift ? `<div style="white-space: pre-line">${esc(p.anschrift)}</div>` : ''}
                    ${Karten.html(p.anschrift, true)}
                    ${tel(p.telefon)} ${p.email ? `<a class="btn btn-default" href="mailto:${esc(p.email)}"><span class="fas fa-envelope"></span> E-Mail</a>` : ''}</div>
                <div class="bt-uw-aktionen">
                    <button type="button" class="btn btn-primary btn-lg" data-kontakt><span class="fas fa-handshake"></span>
                        <span class="bt-lang">Kontakt erfassen</span><span class="bt-kurz">Kontakt</span></button>
                    <button type="button" class="btn btn-default btn-lg" data-scan><span class="fas fa-file-image"></span>
                        <span class="bt-lang">Dokument scannen</span><span class="bt-kurz">Scannen</span></button>
                    <label class="btn btn-default btn-lg" style="font-weight: normal"><span class="fas fa-camera"></span>
                        <span class="bt-lang">Foto aufnehmen</span><span class="bt-kurz">Foto</span>
                        <input type="file" accept="image/*" capture="environment" data-datei style="display: none"></label>
                    <label class="btn btn-default btn-lg" style="font-weight: normal"><span class="fas fa-file-arrow-up"></span>
                        <span class="bt-lang">Dokument hochladen</span><span class="bt-kurz">Hochladen</span>
                        <input type="file" accept="image/*,application/pdf" data-datei style="display: none"></label>
                </div>
                <div class="bt-uw-formular"></div>
                ${liste('Notfallkontakte', p.notfall.map(n => `<div>${esc(n.name)} <span class="text-muted small">${esc(n.rolle)}</span><br>${tel(n.telefon)}</div>`))}
                ${liste('Wichtige Beteiligte', p.rollen.map(r => `<div>${esc(r.rolle)}: ${esc(r.name)}<br>${tel(r.telefon)}</div>`))}
                ${p.notfall.length || p.rollen.length ? `<a class="btn btn-default btn-sm" href="?entryPoint=betreuungVcard&id=${esc(p.id)}">
                    <span class="fas fa-address-card"></span> Kontakte ins Adressbuch (vCard)</a>` : ''}
                ${liste('Gesundheit', [
                    ...g.notfallDiagnosen.map(d => `<div><span class="label label-danger">Notfall</span> ${esc(d)}</div>`),
                    ...(g.allergien.length ? [`<div><strong>Allergien:</strong> ${esc(g.allergien.join(', '))}</div>`] : []),
                    ...(g.medikamente.length ? [`<div><strong>Medikamente:</strong> ${esc(g.medikamente.join('; '))}</div>`] : [])])}
                ${liste('Offene Aufgaben', p.aufgaben.map(a => `<div class="checkbox" style="margin: 6px 0"><label>
                    <input type="checkbox" data-erledigt="${esc(a.id)}" ${a.darf ? '' : 'disabled'}> ${esc(a.name)}
                    <span class="text-muted small">${a.faellig ? 'bis ' + datum(a.faellig) : ''}</span></label></div>`))}
                <a class="bt-uw-akte" href="#Betreuter/view/${esc(p.id)}">Ganze Akte öffnen</a>`);

            $b.find('[data-zurueck]').on('click', () => {
                this.id = null;
                this.zeigeSuche('');
            });
            $b.find('[data-kontakt]').on('click', () => this.kontaktFormular(p));
            $b.find('[data-datei]').on('change', e => e.currentTarget.files[0] && this.hochladen(p, e.currentTarget.files[0]));
            $b.find('[data-scan]').on('click', () => this.createView('scan', 'betreuung:views/unterwegs/scan', {person: p}, v => v.render()));
            $b.find('[data-erledigt]').on('change', e => {
                const el = e.currentTarget;

                el.checked && Espo.Ajax.putRequest(`Task/${el.dataset.erledigt}`, {status: 'Completed'})
                    .then(() => $(el).closest('.checkbox').css('opacity', .5).find('input').prop('disabled', true))
                    .catch(() => el.checked = false);
            });
        }

        kontaktFormular(p) {
            const jetzt = new Date();
            const $f = this.$el.find('.bt-uw-formular');

            $f.html(`<div class="panel panel-default" style="padding: 12px">
                <div class="form-group"><label>Art</label><select class="form-control" name="art">${ARTEN.map(a => `<option>${a}</option>`).join('')}</select></div>
                <div class="row"><div class="col-xs-6 form-group"><label>Datum</label><input type="date" class="form-control" name="datum"
                        value="${heute(jetzt)}"></div>
                    <div class="col-xs-6 form-group"><label>Uhrzeit</label><input type="time" class="form-control" name="uhrzeit"
                        value="${zwei(jetzt.getHours())}:${zwei(jetzt.getMinutes())}"></div></div>
                <div class="form-group"><label>Dauer (Minuten)</label><input type="number" class="form-control" name="dauer" value="30" min="5" step="5"></div>
                <div class="form-group"><label>Notiz</label><textarea class="form-control" name="notiz" rows="4" placeholder="Beobachtungen, Absprachen …"></textarea></div>
                <button type="button" class="btn btn-primary btn-lg" data-speichern>Kontakt speichern</button></div>`);
            Suche.init($f.find('select[name="art"]').get(0));
            $f.find('[data-speichern]').on('click', e => {
                const w = n => $f.find(`[name="${n}"]`).val();

                e.currentTarget.disabled = true;
                Espo.Ajax.postRequest(`Betreuung/unterwegs/person/${p.id}/kontakt`,
                    {art: w('art'), datum: w('datum'), uhrzeit: w('uhrzeit'), dauer: parseInt(w('dauer'), 10) || 30, notiz: w('notiz')})
                    .then(() => {
                        Espo.Ui.success('Kontakt gespeichert');
                        this.ladePerson(p.id);
                    })
                    .catch(() => e.currentTarget.disabled = false);
            });
        }

        hochladen(p, datei) {
            const name = (datei.type.startsWith('image/') ? 'Foto' : 'Dokument') + ' ' + new Date().toLocaleDateString('de-DE');
            const leser = new FileReader();

            Espo.Ui.notify('Lade hoch …');
            leser.onload = () => Espo.Ajax.postRequest('Attachment', {name: datei.name || name, type: datei.type || 'application/octet-stream',
                role: 'Attachment', relatedType: 'Document', field: 'file', file: leser.result})
                .then(a => Espo.Ajax.postRequest('Document', {name, fileId: a.id, status: 'Active', richtung: 'Eingang',
                    dokumentDatum: heute(new Date()), betreuteIds: [p.id], betreuteNames: {[p.id]: p.name}}))
                .then(() => Espo.Ui.success('Abgelegt: ' + name))
                .catch(() => Espo.Ui.error('Hochladen fehlgeschlagen.'));
            leser.readAsDataURL(datei);
        }
    };
});
