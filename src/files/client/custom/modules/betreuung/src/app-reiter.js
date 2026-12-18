/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Tabs der Mac-App (Wunsch des Nutzers, 15.12.2026): jede Seite hat ihren Tab. Büro (Startseite) und jeder Menüpunkt
 * (Posteingang, E-Mail, Betreute, Unterwegs, Kalender, Verzeichnis, Organisation, Vorlagen) sind feste Tabs der App
 * (Schlüssel wie Bereich in app-swiftui/Sources/Betreuung/Arbeitsplatz.swift); jede betreute Person und jedes Dokument
 * im Editor bekommt einen eigenen Tab. Seiten aus einem Menüpunkt gehören in dessen Tab: Vorgänge, Aufgaben,
 * Kontaktnachweise, Dokumente, Institutionen und Kontakte ins Verzeichnis (Listen als dessen Reiter), Vergütung,
 * Registrierung, Vertretungen und Auswertungen in die Organisation, die Vorlagen in die Vorlagen – so bleibt jeder
 * feste Tab bei seinem Thema, statt eine eigene Spur durchs CRM zu ziehen. Nur in den Tabs einer Person bleiben ihre
 * Vorgänge, Aufgaben … beim Weiterklicken in der Akte; Listen und Menüpunkte öffnen auch dort ihren Tab.
 * Die App nimmt die Nachricht „betreuung“ entgegen (window.webkit.messageHandlers); im Browser gibt es sie nicht, dort
 * ändert sich nichts. Klicks fängt lib/app-reiter-start.js ab. Test: tests/js/app-reiter-test.cjs
 */
define('betreuung:app-reiter', [], function () {

    const FEST = [
        [/^#?(Home)?$/, 'buero'],
        [/^#BetreuungPosteingang(\/|$)/, 'posteingang'],
        [/^#Email(\/list)?(\/?$|\?)/, 'email'],
        [/^#Betreuter(\/list)?(\/?$|\?)/, 'personen'],
        [/^#BetreuungUnterwegs(\/|$)/, 'unterwegs'],
        [/^#Calendar(\/|$)/, 'kalender'],
        [/^#BetreuungVerzeichnis(\/|$)/, 'verzeichnis'],
        [/^#BetreuungOrganisation(\/|$)/, 'organisation'],
        [/^#BetreuungVorlagen(\/|$)/, 'vorlagen'],
        [/^#BetreuungArchiv(\/|$)/, 'archiv'],
    ];

    /** Seiten mit Reitern: Adresse des Reiters */
    const SEITE = {verzeichnis: '#BetreuungVerzeichnis', organisation: '#BetreuungOrganisation', vorlagen: '#BetreuungVorlagen'};

    /** Bereich → [Tab, Reiter der Seite] (clientDefs.<Seite>.reiter; Vorlagen nach Bereich) */
    const HEIMAT = {
        Case: ['verzeichnis', 'vorgaenge'], Task: ['verzeichnis', 'aufgaben'], Meeting: ['verzeichnis', 'kontakte'],
        Document: ['verzeichnis', 'dokumente'], Account: ['verzeichnis', 'institutionen'], Contact: ['verzeichnis', 'personen'],
        Email: ['email'],
        BetreuungRegistrierung: ['organisation', 'registrierung'], BetreuungAbrechnung: ['organisation', 'verguetung'],
        BetreuungVertretung: ['organisation', 'vertretung'], BetreuungAuswertung: ['organisation', 'auswertung'],
    };
    ['BetreuungStandardvorgang', 'BetreuungAufgabenvorlage', 'BetreuungBriefvorlage', 'BetreuungAbsenderprofil',
        'BetreuungFormular', 'BetreuungAbrechnungsvorlage'].forEach(s => { HEIMAT[s] = ['vorlagen', s]; });

    const kanal = () => window.webkit && window.webkit.messageHandlers && window.webkit.messageHandlers.betreuung;

    return {
        /**
         * Wohin gehört eine Adresse (Teil ab „#“)?
         * schluessel: fester Tab, „person:<id>“, „editor:<id>“ oder null (bleibt im aktuellen Tab);
         * hash: Adresse im Tab (Listen des Verzeichnisses usw. als Reiter ihrer Seite);
         * immer: auch aus dem Tab einer Person (Menüpunkte, Listen, Personen, Editor) – sonst nur aus festen Tabs.
         *
         * @param {string} hash
         * @return {{schluessel: ?string, hash: string, immer: boolean}}
         */
        ziel(hash) {
            const h = String(hash || '');
            let m;

            for (const [muster, schluessel] of FEST) {
                if (muster.test(h)) {
                    return {schluessel, hash: h, immer: true};
                }
            }

            if ((m = h.match(/^#Betreuter\/view\/([A-Za-z0-9]+)\/?$/))) {
                return {schluessel: 'person:' + m[1], hash: h, immer: true};
            }

            if ((m = h.match(/^#BetreuungEditor\/edit\/([A-Za-z0-9]+)$/))) {
                return {schluessel: 'editor:' + m[1], hash: h, immer: true};
            }

            if ((m = h.match(/^#([A-Za-z]+)(\/(list)?)?(\?.*)?$/)) && HEIMAT[m[1]]) {
                const [tab, reiter] = HEIMAT[m[1]];

                return {schluessel: tab, hash: SEITE[tab] && reiter ? `${SEITE[tab]}/index/reiter=${reiter}` : h, immer: true};
            }

            if ((m = h.match(/^#([A-Za-z]+)\/(view|edit|create)\b/)) && HEIMAT[m[1]]) {
                return {schluessel: HEIMAT[m[1]][0], hash: h, immer: false};
            }

            return {schluessel: null, hash: h, immer: false};
        },

        /** Nur der Tab-Schlüssel einer Adresse (siehe ziel) */
        schluessel(hash) {
            return this.ziel(hash).schluessel;
        },

        /** In der Mac-App? (nur dort gibt es die Nachricht „betreuung“) */
        inApp: () => !!kanal(),

        /**
         * Adresse dieser CRM-Seite in ihrem Tab der App öffnen (vorhandenen wählen oder neuen anlegen).
         *
         * @param {string} hash
         * @return {boolean} false: nicht in der App
         */
        oeffnen(hash) {
            const k = kanal();

            if (!k) {
                return false;
            }

            const z = this.ziel(hash);

            k.postMessage({schluessel: z.schluessel, adresse: location.href.split('#')[0] + z.hash});

            return true;
        },
    };
});
