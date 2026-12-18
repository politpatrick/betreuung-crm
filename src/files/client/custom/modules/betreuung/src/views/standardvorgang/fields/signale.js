/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Hinweise aus der Akte am Standardvorgang (Tools/Vorgaenge/Standardvorgaenge, ADR 0012): beim Bearbeiten unter dem
 * Textfeld eine Zeile „Hinweis hinzufügen“ – Art, Feld der Person (auch eigene Felder), Bedingung und Wert wählen,
 * die fertige Zeile (feld:wohnform=Eigene Wohnung …) wird angehängt. Das Textfeld bleibt für Kenner bearbeitbar.
 */
define('betreuung:views/standardvorgang/fields/signale', ['views/fields/text', 'betreuung:suchauswahl'], function (TextView, Suche) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const ARTEN = [
        ['feld', 'Feld der Person'], ['aufgabenbereich', 'Aufgabenbereich angeordnet'], ['leistung', 'Laufende Zahlung mit Leistungsart'],
        ['position', 'Laufende Zahlung der Position (Stammblatt)'],
        ['vermoegen', 'Vermögensposten der Art'], ['genehmigung', 'Genehmigung (beantragt oder erteilt)'], ['angabe', 'Angaben (Liste)'],
    ];
    const OHNE = ['id', 'deleted', 'createdAt', 'modifiedAt', 'createdBy', 'modifiedBy', 'assignedUser', 'teams', 'name', 'paperlessTagId',
        'aktennummer', 'fristenAngelegt', 'aufbewahrungVonHand', 'letzterKontakt'];

    return class extends TextView {

        afterRender() {
            super.afterRender();

            if (this.isEditMode()) {
                this.helfer();
            }
        }

        /** Werte zur Auswahl je Art (Feld: Felder der Person; sonst die Optionen der passenden Auswahl) */
        werte(art) {
            const md = this.getMetadata();
            const opt = (scope, feld) => (md.get(['entityDefs', scope, 'fields', feld, 'options']) || []).filter(Boolean);

            switch (art) {
                case 'feld': {
                    const felder = md.get(['entityDefs', 'Betreuter', 'fields']) || {};

                    return Object.keys(felder).filter(f => !OHNE.includes(f) && !felder[f].disabled && !felder[f].utility
                        && !['link', 'linkMultiple', 'personName', 'address', 'autoincrement', 'datetime'].includes(felder[f].type)
                        && !/^address[A-Z]/.test(f) && !['firstName', 'lastName', 'salutationName'].includes(f))
                        .map(f => [f, this.translate(f, 'fields', 'Betreuter')])
                        .sort((a, b) => a[1].localeCompare(b[1], 'de'));
                }
                case 'aufgabenbereich':
                    return opt('Betreuter', 'aufgabenkreise').map(o => [o, this.getLanguage().translateOption(o, 'aufgabenkreise', 'Betreuter')]);
                case 'leistung':
                    return opt('BetreuungZahlung', 'leistungsart').map(o => [o, o]);
                case 'position':
                    return opt('BetreuungZahlung', 'kategorie').map(o => [o, o]);
                case 'vermoegen':
                    return [['Vermögen', 'irgendein Vermögensposten'], ['Verbindlichkeit', 'irgendeine Verbindlichkeit'],
                        ...opt('BetreuungVermoegen', 'art').map(o => [o, o])];
                case 'genehmigung':
                    return opt('BetreuungGenehmigung', 'art').map(o => [(o.match(/§ \d+[a-z]?( Abs\. \d+)?/) || [o])[0], o]);
                case 'angabe':
                    return Object.entries(md.get(['app', 'betreuungAngaben', 'arten']) || {}).map(([k, v]) => [k, v.label]);
            }

            return [];
        }

        helfer() {
            const sel = (teil, label, breite) => `<span data-box="${teil}" style="flex: 1 1 ${breite}; min-width: 0">
                <select class="form-control" data-teil="${teil}" aria-label="${label}"></select></span>`;
            const $h = $(`<div class="bt-signal-helfer" style="display:flex; flex-wrap:wrap; gap:var(--8px); align-items:center; margin-top:var(--8px)">
                ${sel('art', 'Art des Hinweises', '16em')}${sel('was', 'Feld oder Wert', '16em')}${sel('op', 'Bedingung', '9em')}
                ${sel('wert', 'Wert', '12em')}<span data-box="wertText"><input class="form-control" data-teil="wertText" aria-label="Wert"
                    style="width:12em" placeholder="Wert"></span>
                <button type="button" class="btn btn-default" data-teil="hinzu"><span class="fas fa-plus fa-sm"></span> Hinweis hinzufügen</button>
            </div>`);
            const $f = n => $h.find(`[data-teil="${n}"]`);
            const box = (n, an) => $h.find(`[data-box="${n}"]`).toggle(an);
            // jede Auswahl als Suchfeld (Vorgabe für eigene Masken); nach neuen Optionen neu aufbauen
            const fuellen = (n, liste) => {
                $f(n).html(liste.map(([k, t]) => `<option value="${esc(k)}">${esc(t)}</option>`).join(''));
                Suche.init($f(n).get(0));
            };
            const optionen = () => {
                const d = this.getMetadata().get(['entityDefs', 'Betreuter', 'fields', $f('was').val()]) || {};

                return d.type === 'bool' ? ['ja'] : (d.options || []).filter(Boolean);
            };

            const wertZeigen = () => {
                const istFeld = $f('art').val() === 'feld';
                const mitWert = istFeld && $f('op').val() !== '';
                const o = optionen();

                box('op', istFeld);
                box('wert', mitWert && o.length > 0);
                box('wertText', mitWert && !o.length);
                mitWert && o.length && fuellen('wert', o.map(w => [w, this.getLanguage().translateOption(w, $f('was').val(), 'Betreuter')]));
            };

            const artGewaehlt = () => {
                fuellen('was', this.werte($f('art').val()));
                Suche.setValue($f('op').get(0), '');
                wertZeigen();
            };

            this.$el.append($h);
            fuellen('art', ARTEN);
            fuellen('op', [['', 'ist ausgefüllt'], ['=', 'ist'], ['!=', 'ist nicht']]);
            $f('art').on('change', artGewaehlt);
            $f('was').on('change', wertZeigen);
            $f('op').on('change', wertZeigen);
            $f('hinzu').on('click', () => {
                const art = $f('art').val();
                const was = $f('was').val();

                if (!was) {
                    return;
                }

                const op = art === 'feld' ? String($f('op').val() || '') : '';
                const wert = op ? (optionen().length ? $f('wert').val() : String($f('wertText').val() || '').trim()) : '';

                if (op && !wert) {
                    Espo.Ui.warning('Bitte einen Wert angeben.');

                    return;
                }

                const bisher = String(this.$element.val() || '').replace(/\s+$/, '');

                this.$element.val(bisher ? `${bisher}\n${art}:${was}${op}${wert}` : `${art}:${was}${op}${wert}`).trigger('change');
                this.trigger('change');
            });
            artGewaehlt();
        }
    };
});
