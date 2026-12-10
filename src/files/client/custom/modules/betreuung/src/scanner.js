/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Dokumentenscan im Browser (Plan 27) mit OpenCV.js (lib/opencv, erst beim ersten Scan geladen): Ecken des Blatts finden
 * (Kanten, größtes Viereck), Perspektive entzerren und aufbereiten – Schwarzweiß (adaptiver Schwellwert), Graustufen
 * oder Farbe mit mehr Kontrast. Ergebnis als JPEG; Texterkennung macht danach paperless.
 */
define('betreuung:scanner', [], function () {

    const PFAD = 'client/custom/modules/betreuung/lib/opencv/opencv.js';
    const LANGE_SEITE = 2000;
    let geladen = null;

    /** OpenCV.js laden. Die Datei meldet sich sonst als AMD-Modul bei EspoCRMs Lader an – darum AMD kurz ausblenden. */
    const laden = () => geladen ??= new Promise((ok, fehler) => {
        const amd = window.define && window.define.amd;
        const skript = document.createElement('script');

        window.define && (window.define.amd = undefined);
        skript.src = PFAD + '?v=4.10.0';
        skript.onerror = () => { window.define && (window.define.amd = amd); geladen = null; fehler(new Error('OpenCV konnte nicht geladen werden.')); };
        skript.onload = async () => {
            window.define && (window.define.amd = amd);

            let cv = window.cv;

            if (cv instanceof Promise) {
                cv = await cv;
            } else if (!cv.Mat) {
                await new Promise(r => cv.onRuntimeInitialized = r);
            }

            // Das Emscripten-Modul hat ein eigenes then(); damit aufgelöst, ruft das Promise es endlos wieder auf
            delete cv.then;
            ok(cv);
        };
        document.head.appendChild(skript);
    });

    const abstand = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);

    /** Ecken in Reihenfolge oben links, oben rechts, unten rechts, unten links. */
    const ordnen = punkte => {
        const summe = [...punkte].sort((a, b) => (a.x + a.y) - (b.x + b.y));
        const differenz = [...punkte].sort((a, b) => (a.y - a.x) - (b.y - b.x));

        return [summe[0], differenz[0], summe[3], differenz[3]];
    };

    /** Vorschlag, wenn kein Blatt erkannt wird: Rahmen mit 6 % Abstand. */
    const rahmen = (b, h) => [{x: b * .06, y: h * .06}, {x: b * .94, y: h * .06}, {x: b * .94, y: h * .94}, {x: b * .06, y: h * .94}];

    return {
        laden,
        ordnen,

        /** Ecken des Blatts im Bild (Koordinaten des Bilds). */
        ecken(cv, leinwand) {
            const b = leinwand.width;
            const h = leinwand.height;
            const faktor = Math.min(1, 800 / Math.max(b, h));
            const quelle = cv.imread(leinwand);
            const klein = new cv.Mat();
            const grau = new cv.Mat();
            const kanten = new cv.Mat();
            const konturen = new cv.MatVector();
            const ebene = new cv.Mat();
            let beste = null;

            try {
                cv.resize(quelle, klein, new cv.Size(Math.round(b * faktor), Math.round(h * faktor)));
                cv.cvtColor(klein, grau, cv.COLOR_RGBA2GRAY);
                cv.GaussianBlur(grau, grau, new cv.Size(5, 5), 0);
                cv.Canny(grau, kanten, 50, 150);
                cv.dilate(kanten, kanten, cv.Mat.ones(3, 3, cv.CV_8U));
                cv.findContours(kanten, konturen, ebene, cv.RETR_LIST, cv.CHAIN_APPROX_SIMPLE);
                let groesste = 0;

                for (let i = 0; i < konturen.size(); i++) {
                    const k = konturen.get(i);
                    const flaeche = cv.contourArea(k);
                    const naeherung = new cv.Mat();

                    cv.approxPolyDP(k, naeherung, 0.02 * cv.arcLength(k, true), true);

                    if (naeherung.rows === 4 && flaeche > groesste && flaeche > 0.2 * klein.cols * klein.rows && cv.isContourConvex(naeherung)) {
                        groesste = flaeche;
                        beste = [0, 1, 2, 3].map(j => ({x: naeherung.data32S[j * 2] / faktor, y: naeherung.data32S[j * 2 + 1] / faktor}));
                    }

                    naeherung.delete();
                    k.delete();
                }
            } finally {
                [quelle, klein, grau, kanten, konturen, ebene].forEach(m => m.delete());
            }

            return beste ? ordnen(beste) : rahmen(b, h);
        },

        /** Blatt entzerren und aufbereiten; modus: sw, grau, farbe. Liefert ein Canvas. */
        entzerren(cv, leinwand, ecken, modus) {
            const [ol, or, ur, ul] = ordnen(ecken);
            let breite = Math.max(abstand(ol, or), abstand(ul, ur));
            let hoehe = Math.max(abstand(ol, ul), abstand(or, ur));
            const faktor = Math.min(1, LANGE_SEITE / Math.max(breite, hoehe));

            breite = Math.round(breite * faktor);
            hoehe = Math.round(hoehe * faktor);

            const quelle = cv.imread(leinwand);
            const von = cv.matFromArray(4, 1, cv.CV_32FC2, [ol.x, ol.y, or.x, or.y, ur.x, ur.y, ul.x, ul.y]);
            const nach = cv.matFromArray(4, 1, cv.CV_32FC2, [0, 0, breite, 0, breite, hoehe, 0, hoehe]);
            const matrix = cv.getPerspectiveTransform(von, nach);
            const gerade = new cv.Mat();
            const ergebnis = new cv.Mat();
            const ziel = document.createElement('canvas');

            try {
                cv.warpPerspective(quelle, gerade, matrix, new cv.Size(breite, hoehe), cv.INTER_LINEAR, cv.BORDER_REPLICATE);

                if (modus === 'farbe') {
                    gerade.convertTo(ergebnis, -1, 1.15, 8);
                } else {
                    cv.cvtColor(gerade, ergebnis, cv.COLOR_RGBA2GRAY);

                    if (modus === 'sw') {
                        cv.adaptiveThreshold(ergebnis, ergebnis, 255, cv.ADAPTIVE_THRESH_GAUSSIAN_C, cv.THRESH_BINARY, 25, 12);
                    } else {
                        ergebnis.convertTo(ergebnis, -1, 1.3, -20);
                    }
                }

                cv.imshow(ziel, ergebnis);
            } finally {
                [quelle, von, nach, matrix, gerade, ergebnis].forEach(m => m.delete());
            }

            return ziel;
        },
    };
});
