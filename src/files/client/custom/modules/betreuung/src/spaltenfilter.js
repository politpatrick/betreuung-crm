/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Spaltenfilter (Wunsch des Nutzers): unter dem Kopf jeder Hauptliste (Dokumente, Institutionen, Kontakte, Aufgaben,
 * Vorgänge …) eine Zeile mit einem Filter je Spalte – Eingabe in Teilen für Text, Namen, Datum und Zahlen, Auswahl für
 * Auswahllisten und Ja/Nein. Die Bedingungen gehen in collection.whereAdditional und wirken zusätzlich zur Suche von
 * EspoCRM. Verknüpfungen (Betreute Person, Zuständig, Bezieht sich auf) werden über die Namen der verknüpften
 * Datensätze gesucht. Eingehängt über lib/spaltenfilter-start.js.
 */
define('betreuung:spaltenfilter', ['betreuung:spaltenfilter-bedingung'], function (B) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const HINWEIS = {text: 'enthält …', zahl: 'z. B. > 100', datum: '2026, 12.2026 …', zeit: '2026, 12.2026 …',
        link: 'Name …', linkMultiple: 'Name …', linkParent: 'Name …'};
    const STIL = `<style id="bt-sf-stil">
        .bt-sf th { padding: 2px 4px 6px !important; font-weight: normal; border-top: 0 !important; }
        .bt-sf .form-control { height: var(--30px) !important; min-height: var(--30px) !important; padding: 2px 8px; font-size: var(--12px);
            line-height: 1.3; min-width: 0; width: 100%; }
        .bt-sf .form-control.bt-sf-aktiv { border-color: var(--input-border-focus); }
        .bt-sf-leer td { padding: 14px 8px !important; }
        </style>`;

    /** Hauptliste einer Seite? (nicht in Panels, Dialogen oder Dashlets) */
    // Hauptlisten; Listen in Panels nur auf Wunsch (Panel mit Klasse bt-spaltenfilter, z. B. Dokumente an der Person)
    const istHauptliste = view => view.collection && view.collection.entityType && view.$el && view.$el.closest('#main').length
        && (!view.$el.closest('.panel, .modal, .dashlet').length || view.$el.closest('.bt-spaltenfilter').length)
        && !view.$el.closest('.modal, .dashlet').length && view.$el.find('table thead').length;

    /** IDs der Datensätze, deren Name den Text enthält (für Verknüpfungen) */
    const passendeIds = async (typen, text) => {
        const ids = [];

        for (const typ of typen) {
            try {
                const r = await Espo.Ajax.getRequest(typ, {select: 'id', maxSize: 200,
                    where: [{type: 'contains', attribute: 'name', value: text}]});

                ids.push(...(r.list || []).map(x => x.id));
            } catch (e) {
                // Bereich nicht lesbar: keine Treffer daraus
            }
        }

        return ids;
    };

    return {
        einrichten(view) {
            if (!istHauptliste(view) || view.$el.find('tr.bt-sf').length) {
                return;
            }

            if (!document.getElementById('bt-sf-stil')) {
                $('head').append(STIL);
            }

            const scope = view.collection.entityType;
            const md = view.getMetadata();
            const felder = md.get(['entityDefs', scope, 'fields']) || {};
            const zustand = view.collection.btSpaltenfilter ??= {};
            const $kopf = view.$el.find('table thead tr').first();
            const zellen = $kopf.children('th').get().map(th => {
                const feld = th.dataset.name;
                const art = feld && felder[feld] ? B.art(felder[feld]) : null;
                const w = zustand[feld] ?? '';

                if (!art) {
                    return '<th></th>';
                }

                if (['auswahl', 'mehrfach', 'bool'].includes(art)) {
                    const optionen = art === 'bool' ? [['ja', 'Ja'], ['nein', 'Nein']]
                        : (felder[feld].options || []).filter(o => o !== '').map(o => [o, view.getLanguage().translateOption(o, feld, scope)]);

                    return `<th><select class="form-control${w ? ' bt-sf-aktiv' : ''}" data-sf="${esc(feld)}" data-art="${art}"><option value=""></option>
                        ${optionen.map(([v, l]) => `<option value="${esc(v)}"${v === w ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></th>`;
                }

                return `<th><input class="form-control${w ? ' bt-sf-aktiv' : ''}" data-sf="${esc(feld)}" data-art="${art}" value="${esc(w)}"
                    placeholder="${esc(HINWEIS[art] || '')}" autocomplete="off" spellcheck="false"></th>`;
            });

            if (!zellen.some(z => z !== '<th></th>')) {
                return;
            }

            $kopf.after(`<tr class="bt-sf">${zellen.join('')}</tr>`);

            if (!view.collection.length && B.aktiv(zustand)) {
                const $leer = $(`<tr class="bt-sf-leer"><td colspan="${zellen.length}" class="text-muted">Keine Treffer für diese Filter.
                    <a role="button" tabindex="0" data-action="btSfLeeren">Filter leeren</a></td></tr>`);

                view.$el.find('table tbody').first().length ? view.$el.find('table tbody').first().append($leer)
                    : view.$el.find('table').first().append($('<tbody>').append($leer));
                $leer.find('[data-action="btSfLeeren"]').on('click keydown', e => {
                    if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') {
                        return;
                    }

                    e.preventDefault();
                    Object.keys(zustand).forEach(k => delete zustand[k]);
                    view.collection.btFokus = null;
                    view.collection.whereAdditional = null;
                    view.collection.offset = 0;
                    view.collection.fetch();
                });
            }

            let warte;
            const $zeile = view.$el.find('tr.bt-sf');
            const anwenden = async () => {
                const heute = new Date().toLocaleDateString('sv-SE');
                const zeitzone = view.getDateTime().timeZone || 'Europe/Berlin';
                const bedingungen = [];

                for (const [feld, wert] of Object.entries(zustand)) {
                    const art = B.art(felder[feld]);
                    const extra = {heute, zeitzone};

                    if (!String(wert).trim()) {
                        continue;
                    }

                    if (['link', 'linkMultiple'].includes(art)) {
                        extra.ids = await passendeIds([md.get(['entityDefs', scope, 'links', feld, 'entity'])].filter(Boolean), wert.trim());
                    } else if (art === 'linkParent') {
                        extra.ids = await passendeIds(felder[feld].entityList || md.get(['entityDefs', scope, 'fields', feld, 'entityList']) || [], wert.trim());
                    }

                    const b = B.bedingung(art, feld, wert, extra);

                    b && bedingungen.push(b);
                }

                view.collection.whereAdditional = bedingungen.length ? bedingungen : null;
                view.collection.offset = 0;
                view.collection.fetch();
            };

            $zeile.on('input change', '[data-sf]', e => {
                const el = e.currentTarget;

                zustand[el.dataset.sf] = el.value;
                el.classList.toggle('bt-sf-aktiv', !!el.value.trim());
                view.collection.btFokus = el.tagName === 'INPUT' ? el.dataset.sf : null;
                clearTimeout(warte);
                warte = setTimeout(anwenden, el.tagName === 'SELECT' ? 0 : 450);
            });

            // Nach dem Neuladen der Liste weiter tippen können
            const fokus = view.collection.btFokus && $zeile.find(`input[data-sf="${view.collection.btFokus}"]`).get(0);

            if (fokus) {
                fokus.focus();
                fokus.setSelectionRange(fokus.value.length, fokus.value.length);
            }
        },
    };
});
