/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Mac-App: Klicks auf Links, deren Seite in einen anderen Tab gehört (betreuung:app-reiter), öffnen diesen Tab, statt
 * die Seite hier zu ersetzen. Der eigene Tab ergibt sich aus der Adresse beim Laden (feste Tabs starten auf ihrer
 * Seite). Im Tab einer Person bleiben ihre Vorgänge, Aufgaben … beim Weiterklicken in der Akte. Gehört die Seite in
 * diesen Tab, aber unter anderer Adresse (Liste der Aufgaben im Verzeichnis → dessen Reiter), geht es dorthin.
 * Abgefangen wird vor EspoCRM (Capture-Phase), damit auch Listen, die selbst navigieren, erfasst sind; Klicks
 * mit ⌘/⇧/⌥/⌃ und Links mit target behält die App selbst. Im Browser ohne Wirkung. Beim Start geladen (metadata app/client).
 */
(function () {
    Espo.loader.require(['betreuung:app-reiter'], AppReiter => {
        if (!AppReiter.inApp()) {
            return;
        }

        const eigener = AppReiter.schluessel(location.hash);

        document.addEventListener('click', e => {
            if (e.button !== 0 || e.metaKey || e.shiftKey || e.altKey || e.ctrlKey || e.defaultPrevented) {
                return;
            }

            const a = e.target.closest && e.target.closest('a[href]');
            const href = a ? a.getAttribute('href') : '';

            if (!href || !href.startsWith('#') || a.target || a.closest('.modal')) {
                return;
            }

            const ziel = AppReiter.ziel(href);
            const inAkte = /^(person|editor):/.test(eigener || '');

            if (!ziel.schluessel || (inAkte && !ziel.immer)) {
                return;
            }

            if (ziel.schluessel === eigener) {
                if (ziel.hash !== href) {
                    e.preventDefault();
                    e.stopPropagation();
                    location.hash = ziel.hash;
                }

                return;
            }

            e.preventDefault();
            e.stopPropagation();
            AppReiter.oeffnen(href);
        }, true);
    });
})();
