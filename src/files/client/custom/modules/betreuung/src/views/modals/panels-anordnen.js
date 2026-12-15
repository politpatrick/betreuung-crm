/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * „Panels anordnen“: Haupt- und Seitenspalte, Reihenfolge (Pfeile), Spalte wechseln, Sichtbarkeit (Häkchen), Reiter je
 * Panel (wo der Bereich Reiter hat), für den angemeldeten Benutzer und diesen Bereich. Mit Reitern getrennt nach Reitern
 * (Wunsch des Nutzers, 14.12.2026): oben dieselbe Segment-Leiste wie auf der Seite, darunter nur die Panels des
 * gewählten Reiters; die Pfeile tauschen innerhalb des Reiters. „Zurücksetzen“ stellt die Anordnung des Büros wieder her.
 */
define('betreuung:views/modals/panels-anordnen', ['views/modal', 'betreuung:panel-anordnung'], function (ModalView, PanelAnordnung) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
        ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    const SPALTEN = {haupt: 'Hauptspalte', seite: 'Seitenspalte'};

    return class extends ModalView {

        templateContent = `
            <p class="text-muted">Gilt nur für dich, für alle Einträge dieses Bereichs und auf allen Geräten.
                Häkchen entfernen blendet ein Panel aus; die Auswahl rechts legt den Reiter fest.</p>
            <div class="btn-group bt-segment bt-panels-reiter" role="tablist" aria-label="Reiter"></div>
            <div class="row">
                <div class="col-sm-6"><h5>Hauptspalte</h5><ul class="list-group bt-panels" data-spalte="haupt"></ul></div>
                <div class="col-sm-6"><h5>Seitenspalte</h5><ul class="list-group bt-panels" data-spalte="seite"></ul></div>
            </div>`

        setup() {
            this.headerText = 'Panels anordnen';
            this.className = 'dialog dialog-record';
            this.reiter = this.options.uebersicht.reiter;
            this.aktiv = null;

            if (this.reiter) {
                // Mit dem Reiter beginnen, der auf der Seite offen ist (betreuung:reiter-leiste merkt ihn sich)
                let offen = null;

                try {
                    offen = sessionStorage.getItem('betreuungReiter.' + this.options.scope);
                } catch (e) {}

                const mitPanels = this.reiter.filter(r => this.anzahl(r.name, this.options.uebersicht));

                this.aktiv = (mitPanels.find(r => r.name === offen) || mitPanels[0] || this.reiter[0]).name;
            }
            this.spalten = {
                haupt: this.options.uebersicht.haupt.map(p => ({...p})),
                seite: this.options.uebersicht.seite.map(p => ({...p})),
            };
            this.buttonList = [
                {name: 'speichern', label: 'Speichern', style: 'primary'},
                {name: 'zuruecksetzen', label: 'Zurücksetzen'},
                {name: 'cancel', label: 'Abbrechen'},
            ];
        }

        anzahl(reiter, spalten = this.spalten) {
            return [...spalten.haupt, ...spalten.seite].filter(p => p.reiter === reiter).length;
        }

        afterRender() {
            this.zeige();
        }

        zeigeReiter() {
            const $leiste = this.$el.find('.bt-panels-reiter');

            if (!this.reiter) {
                $leiste.remove();

                return;
            }

            // Reiter ohne Panels nur, solange sie gewählt sind („Weitere“ erscheint erst bei Bedarf)
            $leiste.html(this.reiter.filter(r => r.name === this.aktiv || this.anzahl(r.name)).map(r => `
                <button type="button" class="btn btn-text${r.name === this.aktiv ? ' active' : ''}" role="tab"
                    aria-selected="${r.name === this.aktiv}" data-reiter="${esc(r.name)}">${esc(r.label)}</button>`).join(''));
            $leiste.find('button').on('click', e => {
                this.aktiv = e.currentTarget.dataset.reiter;
                this.zeige();
            });
        }

        zeige(fokus = null) {
            this.zeigeReiter();

            Object.keys(SPALTEN).forEach(spalte => {
                const liste = this.spalten[spalte];
                const ziel = spalte === 'haupt' ? 'seite' : 'haupt';
                const $ul = this.$el.find(`.bt-panels[data-spalte="${spalte}"]`);
                const sichtbar = liste.map((p, i) => ({p, i})).filter(({p}) => !this.reiter || p.reiter === this.aktiv);
                const nachbar = (i, richtung) => PanelAnordnung.nachbar(liste, i, richtung, this.reiter ? this.aktiv : null);

                $ul.html(sichtbar.length ? sichtbar.map(({p, i}) => `
                    <li class="list-group-item" data-index="${i}" data-name="${esc(p.name)}"
                        style="display:flex; align-items:center; gap:6px; padding:6px 10px">
                        <label style="flex:1; margin:0; font-weight:normal">
                            <input type="checkbox" data-aktion="sichtbar" ${p.hidden ? '' : 'checked'}> ${esc(p.label)}</label>
                        ${this.reiter ? `<select class="form-control input-sm" data-aktion="reiter"
                            style="width:auto" title="Reiter" aria-label="Reiter für ${esc(p.label)}">${this.reiter.map(r =>
                            `<option value="${esc(r.name)}"${r.name === p.reiter ? ' selected' : ''}>${esc(r.label)}</option>`).join('')}</select>` : ''}
                        <button type="button" class="btn btn-default btn-sm" data-aktion="hoch" ${nachbar(i, -1) < 0 ? 'disabled' : ''}
                            title="Nach oben" aria-label="${esc(p.label)} nach oben"><span class="fas fa-arrow-up"></span></button>
                        <button type="button" class="btn btn-default btn-sm" data-aktion="runter" ${nachbar(i, 1) < 0 ? 'disabled' : ''}
                            title="Nach unten" aria-label="${esc(p.label)} nach unten"><span class="fas fa-arrow-down"></span></button>
                        <button type="button" class="btn btn-default btn-sm" data-aktion="wechseln"
                            title="In die ${SPALTEN[ziel]}" aria-label="${esc(p.label)} in die ${SPALTEN[ziel]}">
                            <span class="fas fa-arrow-${spalte === 'haupt' ? 'right' : 'left'}"></span></button>
                    </li>`).join('') : '<li class="list-group-item text-muted">keine Panels</li>');

                $ul.find('[data-aktion]').on('click change', e => {
                    if (e.type === 'click' && ['sichtbar', 'reiter'].includes(e.currentTarget.dataset.aktion)) {
                        return;
                    }

                    this.aktion(spalte, $(e.currentTarget).closest('li').data('index'), e.currentTarget);
                });
            });

            if (fokus) {
                this.$el.find(`li[data-name="${fokus.name}"] [data-aktion="${fokus.aktion}"]`).trigger('focus');
            }
        }

        aktion(spalte, i, el) {
            const liste = this.spalten[spalte];
            const p = liste[i];

            switch (el.dataset.aktion) {
                case 'sichtbar':
                    p.hidden = !el.checked;

                    return;
                case 'reiter':
                    // Das Panel wandert in den anderen Reiter und verschwindet hier aus der Ansicht
                    p.reiter = el.value;
                    break;
                case 'hoch':
                case 'runter': {
                    const j = PanelAnordnung.nachbar(liste, i, el.dataset.aktion === 'hoch' ? -1 : 1, this.reiter ? this.aktiv : null);

                    if (j < 0) {
                        return;
                    }

                    [liste[i], liste[j]] = [liste[j], liste[i]];
                    break;
                }
                case 'wechseln':
                    liste.splice(i, 1);
                    this.spalten[spalte === 'haupt' ? 'seite' : 'haupt'].push(p);
                    break;
            }

            this.zeige({name: p.name, aktion: el.dataset.aktion === 'wechseln' ? 'wechseln' : el.dataset.aktion});
        }

        speichere(wert) {
            const alle = {...(this.getPreferences().get('betreuungPanels') || {})};

            if (wert) {
                alle[this.options.scope] = wert;
            } else {
                delete alle[this.options.scope];
            }

            Espo.Ui.notify(' ... ');

            this.getPreferences().save({betreuungPanels: alle}, {patch: true}).then(() => {
                Espo.Ui.notify(false);
                this.close();
                window.location.reload();
            });
        }

        actionSpeichern() {
            const alle = [...this.spalten.haupt, ...this.spalten.seite];

            this.speichere({
                haupt: this.spalten.haupt.map(p => p.name),
                seite: this.spalten.seite.map(p => p.name),
                hidden: alle.filter(p => p.hidden).map(p => p.name),
                // nur Abweichungen vom Standard speichern, damit spätere Standard-Änderungen ankommen
                ...(this.reiter ? {reiter: Object.fromEntries(alle.filter(p => p.reiter !== p.standard).map(p => [p.name, p.reiter]))} : {}),
            });
        }

        actionZuruecksetzen() {
            this.speichere(null);
        }
    };
});
