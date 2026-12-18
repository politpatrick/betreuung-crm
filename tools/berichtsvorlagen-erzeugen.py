#!/usr/bin/env python3
# Erzeugt die Berichtsvorlagen nach § 1863 BGB (Anfangs-, Jahres-, Schlussbericht) als Word-Vorlagen mit Platzhaltern:
# src/scripts/bericht-anfang.docx, bericht-jahr.docx, bericht-schluss.docx
# Gliederung 0–7 nach dem Skill „betreuerbericht-vorlage“. Ausfüllhinweise stehen als Word-Kommentare an den
# Überschriften – sie erscheinen nicht im Ausdruck/PDF (ausgeblendeter Text würde ONLYOFFICE mitdrucken).
# Aufruf: python3 tools/berichtsvorlagen-erzeugen.py
# Die MD5 der bisher ausgelieferten Fassungen stehen in src/scripts/vorlagen-fruehere.json (build.sh, aus der
# Git-Historie); nur dann ersetzt die Installation (Migration/Vorlagen) unveränderte Vorlagen beim Nutzer.
# SPDX-License-Identifier: AGPL-3.0-or-later
import json
import pathlib, zipfile
from xml.sax.saxutils import escape

ZIEL = pathlib.Path(__file__).resolve().parent.parent / 'src/scripts'
W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" ' \
    'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
AKZENT = '1F3864'
RAHMEN = 'A6A6A6'
EURO = r'\# "#.##0,00 €"'

# ---------------------------------------------------------------- Bausteine

def run(text, bold=False, size=None, color=None, italic=False, underline=False):
    rpr = ''.join([
        '<w:b/>' if bold else '', '<w:i/>' if italic else '',
        '<w:u w:val="single"/>' if underline else '',
        f'<w:color w:val="{color}"/>' if color else '',
        f'<w:sz w:val="{size}"/><w:szCs w:val="{size}"/>' if size else '',
    ])
    inner = '<w:br/>'.join(f'<w:t xml:space="preserve">{escape(p)}</w:t>' for p in text.split('\n'))
    return f'<w:r><w:rPr>{rpr}</w:rPr>{inner}</w:r>'

def para(*runs, style=None, align=None, after=None, before=None, keep=False):
    ppr = (f'<w:pStyle w:val="{style}"/>' if style else '') + ('<w:keepNext/>' if keep else '') \
        + (f'<w:spacing w:before="{before or 0}" w:after="{after or 0}"/>' if after is not None or before is not None else '') \
        + (f'<w:jc w:val="{align}"/>' if align else '')
    return f'<w:p><w:pPr>{ppr}</w:pPr>{"".join(runs)}</w:p>'

def feld(code, ergebnis):
    return ('<w:r><w:fldChar w:fldCharType="begin" w:dirty="true"/></w:r>'
            f'<w:r><w:instrText xml:space="preserve"> {escape(code)} </w:instrText></w:r>'
            f'<w:r><w:fldChar w:fldCharType="separate"/></w:r>{ergebnis}'
            '<w:r><w:fldChar w:fldCharType="end"/></w:r>')

class Kommentare:
    def __init__(self):
        self.liste = []

    def an(self, runs, text):
        """Hängt einen Kommentar (Ausfüllhinweis) an die übergebenen Runs."""
        i = len(self.liste)
        self.liste.append(text)
        return f'<w:commentRangeStart w:id="{i}"/>{runs}<w:commentRangeEnd w:id="{i}"/>' \
               f'<w:r><w:commentReference w:id="{i}"/></w:r>'

    def xml(self):
        teile = []
        for i, text in enumerate(self.liste):
            absaetze = ''.join(f'<w:p><w:r><w:t xml:space="preserve">{escape(z)}</w:t></w:r></w:p>' for z in text.split('\n'))
            teile.append(f'<w:comment w:id="{i}" w:author="Vorlage" w:initials="V">{absaetze}</w:comment>')
        return f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:comments {W}>{"".join(teile)}</w:comments>'

def zelle(inhalt, breite, grau=False, rechts=False):
    shd = f'<w:shd w:val="clear" w:color="auto" w:fill="EFEFEF"/>' if grau else ''
    if not inhalt.startswith('<w:p>'):
        inhalt = para(inhalt, align='right' if rechts else None)
    return f'<w:tc><w:tcPr><w:tcW w:w="{breite}" w:type="dxa"/>{shd}</w:tcPr>{inhalt}</w:tc>'

def tabelle(zeilen, spalten):
    rand = ''.join(f'<w:{s} w:val="single" w:sz="4" w:color="{RAHMEN}"/>' for s in ('top', 'left', 'bottom', 'right', 'insideH', 'insideV'))
    grid = ''.join(f'<w:gridCol w:w="{b}"/>' for b in spalten)
    return (f'<w:tbl><w:tblPr><w:tblW w:w="{sum(spalten)}" w:type="dxa"/><w:tblBorders>{rand}</w:tblBorders>'
            '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="60" w:type="dxa"/><w:left w:w="110" w:type="dxa"/>'
            '<w:bottom w:w="60" w:type="dxa"/><w:right w:w="110" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            f'<w:tblGrid>{grid}</w:tblGrid>{"".join(zeilen)}</w:tbl>' + para(after=120))

def zeile(*zellen, kopf=False):
    return f'<w:tr><w:trPr><w:cantSplit/>{"<w:tblHeader/>" if kopf else ""}</w:trPr>{"".join(zellen)}</w:tr>'

# ---------------------------------------------------------------- Tabellen

def daten_tabelle(art):
    l, r = 3000, 6638
    z = lambda k, v: zeile(zelle(run(k, bold=True, size=20), l, grau=True), zelle(v if v.startswith('<w:p>') else run(v), r))
    zeitraum = {'anfang': ('Bestellung am', '{{betreuter.bestelltAm}}'),
                'jahr': ('Berichtszeitraum', '{{berichtszeitraum}}'),
                'schluss': ('Berichtszeitraum', '{{berichtszeitraum}}')}[art]
    return tabelle([
        z('Name, Vorname', '{{betreuter.nachname}}, {{betreuter.vorname}}'),
        z('Geburtsdatum', '{{betreuter.geburtsdatum}}'),
        z('Wohnanschrift', '{{betreuter.strasse}}, {{betreuter.plzOrt}}'),
        z('Aktenzeichen', '{{betreuter.aktenzeichen}} (Aktennummer {{betreuter.aktennummer}})'),
        z('Betreuungsgericht', '{{gericht.name}}'),
        z('Betreuer:in', '{{absender.name}}'),
        z(*zeitraum),
        z('Betreuungsart', '{{betreuter.betreuungsart}}'),
        z('Aufgabenbereiche', '{{betreuter.aufgabenkreise}}'),
        z('Einwilligungsvorbehalt', '{{betreuter.einwilligungsvorbehalt}}'),
    ], [l, r])

def summen_tabelle(titel, liste, marke):
    """Monatstabelle aus den laufenden Zahlungen: eine Zeile je Zahlung (DocxMerge wiederholt sie), Summe als Formel
    über alle Zeilen; der Platzhalter im Ergebnis zeigt die Summe auch ohne Neuberechnung."""
    l, r = 6838, 2800
    kopf = zeile(zelle(run(titel, bold=True, size=20), l, grau=True),
                 zelle(run('monatlich', bold=True, size=20), r, grau=True, rechts=True), kopf=True)
    eintrag = zeile(zelle(run('{{%s.anzeige}}' % liste), l), zelle(run('{{%s.monatlich}}' % liste), r, rechts=True))
    nr = {'SummeEinnahmen': 901, 'SummeAusgaben': 902}[marke]
    summe = f'<w:bookmarkStart w:id="{nr}" w:name="{marke}"/>' \
            + feld('=SUM(B2:B{{%s.letzteZeile}}) %s' % (liste, EURO), run('{{%s.summe}} €' % liste, bold=True)) \
            + f'<w:bookmarkEnd w:id="{nr}"/>'
    fuss = zeile(zelle(run(f'Summe {titel}', bold=True), l, grau=True),
                 zelle(para(summe, align='right'), r, grau=True))
    return tabelle([kopf, eintrag, fuss], [l, r])

def monats_tabellen():
    return ''.join([
        summen_tabelle('Einnahmen', 'einnahmen', 'SummeEinnahmen'),
        summen_tabelle('Ausgaben', 'ausgaben', 'SummeAusgaben'),
        tabelle([zeile(zelle(run('Monatlicher Überschuss (+) / Fehlbetrag (–)', bold=True), 6838, grau=True),
                       zelle(para(feld(f'=SummeEinnahmen-SummeAusgaben {EURO}', run('{{zahlungen.saldo}} €', bold=True)), align='right'),
                             2800, grau=True))], [6838, 2800]),
    ])

def zahlungs_tabelle(titel, liste):
    """Übersicht laufende Zahlungen: alle Angaben je Zahlung, Summe der Monatsbeträge."""
    b = [1888, 1700, 1050, 1350, 1150, 1250, 1250]
    k = lambda t, w, rechts=False: zelle(run(t, bold=True, size=18), w, grau=True, rechts=rechts)
    kopf = zeile(k(titel, b[0]), k('von / an', b[1]), k('Betrag', b[2], True), k('Turnus', b[3]), k('monatlich', b[4], True),
                 k('Beginn', b[5]), k('Ende', b[6]), kopf=True)
    z = lambda f, w, rechts=False: zelle(run('{{%s.%s}}' % (liste, f), size=18), w, rechts=rechts)
    eintrag = zeile(z('bezeichnung', b[0]), z('partner', b[1]), z('betrag', b[2], True), z('turnus', b[3]),
                    z('monatlich', b[4], True), z('beginn', b[5]), z('ende', b[6]))
    leer = lambda w: zelle(run(''), w, grau=True)
    fuss = zeile(zelle(run(f'Summe {titel} monatlich', bold=True, size=18), b[0], grau=True), leer(b[1]), leer(b[2]), leer(b[3]),
                 zelle(para(feld('=SUM(E2:E{{%s.letzteZeile}}) %s' % (liste, EURO), run('{{%s.summe}} €' % liste, bold=True, size=18)),
                            align='right'), b[4], grau=True), leer(b[5]), leer(b[6]))
    return tabelle([kopf, eintrag, fuss], b)

def vermoegens_tabelle(beginn, ende):
    """Reinvermögen zu Beginn und Ende des Berichtszeitraums aus den Vermögensposten (Panel „Vermögen“)."""
    l, r = 6838, 2800
    z = lambda k, v: zeile(zelle(run(k), l), zelle(v, r, rechts=True))
    return tabelle([
        zeile(zelle(run('Vermögensentwicklung', bold=True, size=20), l, grau=True),
              zelle(run('Betrag', bold=True, size=20), r, grau=True, rechts=True), kopf=True),
        z(beginn, run('{{vermoegen.beginn}}')),
        z(ende, run('{{vermoegen.ende}}')),
        zeile(zelle(run('Veränderung', bold=True), l, grau=True),
              zelle(para(feld(f'=B3-B2 {EURO}', run('0,00 €', bold=True)), align='right'), r, grau=True)),
    ], [l, r])

def posten_tabelle(titel, liste):
    """Vermögensverzeichnis: eine Zeile je Posten (DocxMerge wiederholt sie) mit Stand und Nachweis, Summe als Formel."""
    b = [2300, 1500, 2050, 1300, 1338, 1150]
    k = lambda t, w, rechts=False: zelle(run(t, bold=True, size=18), w, grau=True, rechts=rechts)
    kopf = zeile(k(titel, b[0]), k('Art', b[1]), k('Institut, IBAN/Nr.', b[2]), k('Stand vom', b[3]), k('Betrag', b[4], True),
                 k('Nachweis', b[5]), kopf=True)
    z = lambda f, w, rechts=False: zelle(run('{{%s.%s}}' % (liste, f), size=18), w, rechts=rechts)
    institut = zelle(para(run('{{%s.institut}}' % liste, size=18)) + para(run('{{%s.nummer}}' % liste, size=16, color='6B6B6B')), b[2])
    eintrag = zeile(z('bezeichnung', b[0]), z('art', b[1]), institut, z('standVom', b[3]), z('betrag', b[4], True), z('nachweis', b[5]))
    leer = lambda w: zelle(run(''), w, grau=True)
    fuss = zeile(zelle(run(f'Summe {titel}', bold=True, size=18), b[0], grau=True), leer(b[1]), leer(b[2]), leer(b[3]),
                 zelle(para(feld('=SUM(E2:E{{%s.letzteZeile}}) %s' % (liste, EURO), run('{{%s.summe}} €' % liste, bold=True, size=18)),
                            align='right'), b[4], grau=True), leer(b[5]))
    return tabelle([kopf, eintrag, fuss], b)

def herausgabe_tabelle():
    b = [3400, 3000, 1600, 1638]
    k = lambda t, w: zelle(run(t, bold=True, size=20), w, grau=True)
    leer = zeile(*[zelle(run(''), w) for w in b])
    return tabelle([zeile(k('Gegenstand (Vermögen, Unterlagen, Schlüssel …)', b[0]), k('herausgegeben an', b[1]),
                          k('am', b[2]), k('Nachweis', b[3]), kopf=True), leer, leer, leer], b)

# □ statt ☐: Arial (bzw. Liberation Sans in ONLYOFFICE) hat kein ☐, im PDF fehlte das Kästchen. Ankreuzen: □ → ■
KASTEN = lambda: run('□', size=28)

def akte(titel, platzhalter):
    """Vorbefüllte Liste aus der Akte (Platzhalter), mit kleinem Titel – zum Prüfen und Ausformulieren."""
    return (para(run(titel, bold=True, size=18, color='6B6B6B'), keep=True, before=60, after=20)
            + para(run(platzhalter, size=20), style='Berichtstext', align='left'))

def kaestchen(optionen):
    return ''.join(para(KASTEN(), run(' ' + o), after=40) for o in optionen)


# ---------------------------------------------------------------- Hinweise (Kommentare)

H = {
    'vorbemerkung': 'Ausfüllhinweise stehen als Kommentare an den Überschriften und werden nicht gedruckt.\n'
        'Unterlagen erst sichten, dann nach dieser Gliederung ordnen. Fehlt zu einem Punkt etwas: '
        '„Hierzu liegen keine Angaben vor.“ – nichts ergänzen, was sich nicht aus Unterlagen oder Gesprächen ergibt.\n'
        'Drei Perspektiven erkennbar trennen: (a) Aussagen/Wünsche der betreuten Person („Laut eigener Aussage …“), '
        '(b) eigene Beobachtung („Im persönlichen Kontakt zeigte sich …“), (c) fachliche Einschätzung („Fachlich wird eingeschätzt …“).\n'
        'Bei jeder Tätigkeit die Eingriffsstufe nennen: Beratung/unterstützte Entscheidungsfindung – gemeinsames Handeln – '
        'stellvertretende Ausführung (mit/ohne Rücksprache). Unterstützung vor Vertretung (§ 1821 Abs. 2 BGB, UN-BRK).\n'
        'Kommentare vor dem Versand als Word-Datei löschen (Überprüfen → Alle Kommentare löschen).',
    'daten': 'Wird aus der Akte gefüllt (Stammdaten der Person, Berichtszeitraum ab dem letzten erledigten Bericht). '
        'Datum des Beschlusses zu den Aufgabenbereichen ggf. ergänzen.',
    '1.1': 'Kurzes Porträt der aktuellen Lebenslage. Psychisches und physisches Befinden im Alltag. Einschneidende '
        'Veränderungen (Umzug, Verlust von Bezugspersonen, Unfälle)? Längere Auslandsaufenthalte: Zeitraum und Auswirkungen.',
    '1.2': 'Fokus auf Selbstständigkeit: Was bewältigt die Person allein (Haushalt, Arztbesuche, Umgang mit Geld)? Vorhandene Kompetenzen.',
    '1.3': 'Konkrete Herausforderungen, Grenzen, Gefahren für Person oder Vermögen. Wie wurde der Unterstützungsbedarf ermittelt '
        '(Gespräch, Beobachtung, Fachberichte)? Welche Unterstützungsform war jeweils erforderlich?',
    '1.4': 'Geschlossene Unterbringung oder freiheitsentziehende Maßnahmen (§ 1831 BGB, § 312 FamFG): Bettgitter, Fixierung, '
        'sedierende Medikamente? Gerichtlich genehmigt? Mildere Alternativen geprüft? Rückblickende Bewertung. '
        'Wenn nicht zutreffend: „Unterbringungen oder freiheitsentziehende Maßnahmen gab es nicht.“',
    '1.5': 'Wohnform (eigene Wohnung, Pflegeheim, besondere Wohnform). Installierte Hilfen (Pflegedienst, Eingliederungshilfe, '
        'Betreutes Wohnen). Entwicklung und Annahme durch die betreute Person. Bei Wohnortwechsel: Gründe und Haltung der Person.',
    '1.6': 'Arbeit (allgemeiner Arbeitsmarkt, WfbM, Tagesförderstätte), arbeitssuchend, Rente, Bürgergeld? Tagesstruktur, '
        'Wünsche und Perspektiven zur beruflichen Teilhabe.',
    '2': 'Kontakte zu Angehörigen, Freunden, Nachbarn. Wurden Angehörige einbezogen oder erhielten sie Auskünfte? '
        'Ressourcen im Umfeld für eine spätere ehrenamtliche Betreuung?',
    '3': 'Maßgebliche Diagnosen. Behandlungen, Therapien, Krankenhausaufenthalte. Medikamente (Wirkung, Wechselwirkungen, '
        'Dosierung) – wer stellt die Versorgung sicher, ggf. Delegation? Einwilligungen, ärztliche Zwangsmaßnahmen? '
        'Patientenverfügung/Behandlungsvereinbarung vorhanden und mit der Person besprochen?',
    '4.1': 'Nur grober Überblick – Rechnungslegung bzw. Vermögensverzeichnis gesondert. Die Tabellen rechnen: Beträge eintragen, '
        'danach Felder aktualisieren (Word: alles markieren, F9; ONLYOFFICE: Rechtsklick auf die Summe → Feld aktualisieren).\n'
        'Im Text: Entwicklung des Vermögens und Gründe, eigene Handhabung der Finanzen, Absprachen zu Konto und Bargeld, '
        'Schulden/Pfändungen/P-Konto, Einwilligungsvorbehalt, Besonderheiten (Kfz, Immobilie, Bestattungsvorsorge).',
    '4.2': 'Bearbeitete Ansprüche und Anträge mit Ergebnis. Wer hat es erledigt – die Person allein, mit Unterstützung oder '
        'stellvertretend? Erforderliche Unterstützungsform.',
    '5.1': 'Geäußerte Wünsche zur Lebensgestaltung und zur Betreuung. Nicht umgesetzte Wünsche: warum? Ermittlung mutmaßlicher '
        'Wünsche. Entscheidungen gegen den erklärten Willen zwingend begründen.',
    '5.2': 'Konkrete Ziele/Meilensteine für den nächsten Zeitraum (z. B. Schuldenregulierung, Pflegegrad, Umzug).',
    '5.3': 'Tätigkeiten nach Themenbereichen mit Eingriffsstufe. „Unterstützung vor Vertretung“ muss erkennbar sein. '
        'Maßnahmen zur Wiederherstellung der Fähigkeit, eigene Angelegenheiten zu besorgen (§ 1821 Abs. 6 BGB).',
    '6.1': 'Wie oft, wann, wo (persönlich, telefonisch, schriftlich)? Verlauf der Kommunikation, Beteiligung an Entscheidungen.',
    '6.2': 'Zusammenarbeit mit Fachstellen, Behörden, Pflegediensten, Angehörigen – Anlass, Häufigkeit, Ergebnis.',
    '7.1': 'Sinngemäße Wiedergabe der Sicht der betreuten Person. Zufrieden mit Erreichbarkeit und Art der Unterstützung?',
    '7.2': 'Möchte die Person die Betreuung behalten? Wunsch nach Aufhebung, Einschränkung oder Erweiterung?',
    '7.3': 'Fazit und Empfehlung. Betreuung noch passend? Angelegenheiten wieder selbst wahrnehmbar? Einwilligungsvorbehalt '
        'noch erforderlich? Ehrenamtliche Führung möglich (§ 1863 Abs. 3 Nr. 4 BGB)? Genau ein Kästchen ankreuzen (□ durch ■ ersetzen).',
}

# Hinweise und Zusätze der nummerierten Abschnitte stehen im Leitfaden des Jahresbericht-Gesprächs (eine Quelle für
# Vorlage und Gesprächsführung, Plan 26b)
LEITFADEN = json.loads((ZIEL.parent / 'files/custom/Espo/Modules/Betreuung/Resources/metadata/app/betreuungGespraeche.json')
                       .read_text(encoding='utf-8'))
ABSCHNITTE = {a['nr']: a for s in LEITFADEN['jahresbericht']['schritte'] for a in s['abschnitte']}
H.update({nr: a['hinweis'] for nr, a in ABSCHNITTE.items()})
EINSCHAETZUNG = LEITFADEN['jahresbericht']['empfehlung']

# ---------------------------------------------------------------- Gliederungen

def gliederung(art):
    """Liste aus (typ, text, hinweis)."""
    g = []
    h1 = lambda t, k=None: g.append(('h1', t, H.get(k)))
    h2 = lambda t, k: g.append(('h2', t, H.get(k)))
    # im Jahresbericht trägt der Textabsatz den Platzhalter des Gesprächs (Plan 26b): {{gespraech.<nr>}}
    text = lambda nr=None: g.append(('text', nr if art == 'jahr' else '', None))

    h1('0. Persönliche Daten', 'daten'); g.append(('daten', '', None))

    if art == 'schluss':
        h1('1. Änderungen der persönlichen Verhältnisse seit dem letzten Jahresbericht')
        h2('1.1 Persönliche Situation und persönlicher Eindruck', '1.1'); text()
        h2('1.2 Unterbringungen und freiheitsentziehende Maßnahmen', '1.4'); text()
        h2('1.3 Wohnen, Versorgung und Teilhabeleistungen', '1.5'); text()
    else:
        h1('1. Lebens-, Wohn- und Arbeitssituation')
        h2('1.1 Allgemeine Befindlichkeit, persönliche Situation, persönlicher Eindruck', '1.1'); text('1.1')
        h2('1.2 Fähigkeiten und Ressourcen', '1.2'); text('1.2')
        h2('1.3 Beeinträchtigungen und Problemlagen', '1.3'); text('1.3')
        h2('1.4 Unterbringungen und freiheitsentziehende Maßnahmen', '1.4'); text('1.4')
        h2('1.5 Ambulante/stationäre Versorgung und Teilhabeleistungen', '1.5'); text('1.5')
        h2('1.6 Beschäftigung und Tagesstruktur', '1.6'); text('1.6')

    h1('2. Familiäre und soziale Kontakte', '2'); text('2')
    h1('3. Gesundheitliche Entwicklung', '3'); text('3')

    h1('4. Finanzielle Situation')
    h2('4.1 Vermögenslage und Entwicklung', '4.1')
    g.append(('monat', '', None))
    if art == 'jahr':
        g.append(('vermoegen', ('Vermögen zu Beginn des Berichtszeitraums', 'Vermögen am Ende des Berichtszeitraums'), None))
    if art == 'schluss':
        g.append(('vermoegen', ('Vermögen laut letztem Jahresbericht', 'Vermögen bei Beendigung'), None))
    text('4.1')
    h2('4.2 Regelungsbedarfe gegenüber Behörden, Versicherungen und Sozialleistungsträgern', '4.2'); text('4.2')
    if art == 'schluss':
        g.append(('h2', '4.3 Herausgabe von Vermögen und Unterlagen (§ 1872 Abs. 3 Satz 1 BGB)',
                  'An wen wurden Vermögen, Unterlagen und Schlüssel herausgegeben (neue:r Betreuer:in, betreute Person, Erben)? '
                  'Wann, mit welchem Nachweis? Die Schlussrechnung (§ 1872 Abs. 2 BGB) wird gesondert eingereicht.'))
        g.append(('herausgabe', '', None)); text()

    if art == 'anfang':
        h1('5. Wünsche, Ziele und Maßnahmen der Betreuung')
        h2('5.1 Wünsche der betreuten Person hinsichtlich der Betreuung', '5.1')
        g.append(('akte', ('Wünsche laut Akte (Ziele und Stammblatt):', '{{ziele.wuensche}}'), None))
        text()
        h2('5.2 Ziele der Betreuung', '5.2')
        g.append(('akte', ('Ziele laut Akte:', '{{ziele.offen}}'), None))
        text()
        h2('5.3 Bereits durchgeführte und beabsichtigte Maßnahmen', '5.3')
        g.append(('akte', ('Maßnahmen je Ziel (Unterstützungsform):', '{{ziele.massnahmen}}'), None))
        g.append(('akte', ('Offene Vorgänge laut Akte:', '{{vorgaenge.offen}}'), None))
        g.append(('akte', ('Im Berichtszeitraum abgeschlossen:', '{{vorgaenge.abgeschlossen}}'), None))
        g.append(('akte', ('Erledigte Aufgaben im Berichtszeitraum:', '{{aufgaben.erledigt}}'), None))
        text()
    elif art == 'jahr':
        h1('5. Ziele, Tätigkeiten und Maßnahmen der Betreuung')
        h2('5.1 Wünsche der betreuten Person', '5.1')
        g.append(('akte', ('Wünsche laut Akte (Ziele und Stammblatt):', '{{ziele.wuensche}}'), None))
        text('5.1')
        g.append(('h2', '5.2 Umsetzung der bisherigen Ziele und Ziele für den nächsten Zeitraum',
                  ABSCHNITTE['5.2']['vorspann'] + ' ' + H['5.2']))
        g.append(('akte', ('Bisherige Ziele und ihr Stand:', '{{ziele.umsetzung}}'), None))
        g.append(('akte', ('Ziele laut Akte:', '{{ziele.offen}}'), None))
        text('5.2')
        h2('5.3 Durchgeführte und beabsichtigte Maßnahmen', '5.3')
        g.append(('akte', ('Maßnahmen je Ziel (Unterstützungsform):', '{{ziele.massnahmen}}'), None))
        g.append(('akte', ('Offene Vorgänge laut Akte:', '{{vorgaenge.offen}}'), None))
        g.append(('akte', ('Im Berichtszeitraum abgeschlossen:', '{{vorgaenge.abgeschlossen}}'), None))
        g.append(('akte', ('Erledigte Aufgaben im Berichtszeitraum:', '{{aufgaben.erledigt}}'), None))
        text('5.3')
    else:
        h1('5. Umsetzung der Betreuungsziele und Maßnahmen')
        g.append(('h2', '5.1 Umsetzung der bisherigen Ziele',
                  'Was wurde von den Zielen des letzten Jahresberichts erreicht, was nicht und warum?'))
        g.append(('akte', ('Bisherige Ziele und ihr Stand:', '{{ziele.umsetzung}}'), None))
        text()
        g.append(('h2', '5.2 Durchgeführte Maßnahmen, insbesondere gegen den Willen der betreuten Person',
                  H['5.3'] + ' Maßnahmen gegen den Willen der Person zwingend begründen.'))
        g.append(('akte', ('Maßnahmen je Ziel (Unterstützungsform):', '{{ziele.massnahmen}}'), None))
        g.append(('akte', ('Offene Vorgänge laut Akte:', '{{vorgaenge.offen}}'), None))
        g.append(('akte', ('Im Berichtszeitraum abgeschlossen:', '{{vorgaenge.abgeschlossen}}'), None))
        g.append(('akte', ('Erledigte Aufgaben im Berichtszeitraum:', '{{aufgaben.erledigt}}'), None))
        text()
        g.append(('h2', '5.3 Offene Angelegenheiten zur Übergabe',
                  'Laufende Anträge, Verfahren, Fristen und Zusagen, die die Nachfolge kennen muss.')); text()

    h1('6. Art, Umfang und Anlass der persönlichen Kontakte')
    kontaktliste = ('akte', ('Persönliche Kontakte im Berichtszeitraum laut Akte ({{kontakte.anzahl}}):', '{{kontakte}}'), None)
    if art == 'jahr':
        g.append(('h2', '6.1 Zusammenarbeit im Berichtszeitraum', H['6.1'] + ' ' + ABSCHNITTE['6.1']['nachsatz']))
        g.append(kontaktliste); text('6.1')
        g.append(('kaestchen', ['Der Bericht wurde mit der betreuten Person besprochen am __.__.____.',
                                'Der Bericht wurde nicht besprochen, weil: '], None))
    else:
        h2('6.1 Zusammenarbeit im Berichtszeitraum', '6.1'); g.append(kontaktliste); text()
    h2('6.2 Kooperation mit Dritten', '6.2')
    if art == 'jahr':
        g.append(('akte', ('Kooperation mit Dritten laut Akte ({{kooperation.anzahl}}):', '{{kooperation}}'), None))
    text('6.2')

    if art == 'schluss':
        h1('7. Sichtweise der betreuten Person')
        h2('7.1 Äußerung zur Kontaktgestaltung und Zusammenarbeit', '7.1'); text()
        g.append(('h2', '7.2 Äußerung zur Umsetzung der Ziele und zu den Maßnahmen',
                  'Sicht der betreuten Person zu den Punkten 5.1 und 5.2 (§ 1863 Abs. 4 Satz 2 i. V. m. Abs. 3 Satz 3 Nr. 5 BGB).'))
        text()
    else:
        h1('7. Einschätzung des betreuungsrelevanten Unterstützungsbedarfs')
        h2('7.1 Äußerung der betreuten Person zur Kontaktgestaltung und Zusammenarbeit', '7.1'); text('7.1')
        h2('7.2 Äußerung der betreuten Person zur Erforderlichkeit der Betreuung', '7.2'); text('7.2')
        h2('7.3 Begründung der Einschätzung durch die Betreuerin bzw. den Betreuer', '7.3'); text('7.3')
        g.append(('kaestchen_titel', 'Einschätzung:', None))
        # Jahresbericht: Kästchen aus dem Gespräch (■ gewählt, sonst □)
        g.append(('kaestchen_gespraech' if art == 'jahr' else 'kaestchen', EINSCHAETZUNG, None))
    return g

ARTEN = {
    'anfang': dict(titel='Anfangsbericht', norm='§ 1863 Abs. 1 BGB',
                   einleitung='anbei übersende ich den Anfangsbericht über die persönlichen Verhältnisse der betreuten Person '
                              'gemäß § 1863 Abs. 1 BGB.',
                   anlagen=['Vermögensverzeichnis gemäß § 1835 BGB']),
    'jahr': dict(titel='Jahresbericht', norm='§ 1863 Abs. 3 BGB',
                 einleitung='anbei übersende ich den Jahresbericht über die persönlichen Verhältnisse der betreuten Person '
                            'gemäß § 1863 Abs. 3 BGB.',
                 anlagen=['Rechnungslegung gemäß § 1865 BGB']),
    'schluss': dict(titel='Schlussbericht', norm='§ 1863 Abs. 4 BGB',
                    einleitung='anbei übersende ich den Schlussbericht gemäß § 1863 Abs. 4 BGB mit den seit dem letzten '
                               'Jahresbericht eingetretenen Änderungen der persönlichen Verhältnisse.',
                    anlagen=['Schlussrechnung gemäß § 1872 Abs. 2 BGB', 'Nachweise über die Herausgabe']),
}

# ---------------------------------------------------------------- Dokument

def dokument(art):
    a = ARTEN[art]
    k = Kommentare()
    teile = [
        # Briefkopf wie im Standardbrief
        para(run('{{absender.name}}', bold=True, size=26), align='right'),
        para(run('{{absender.zusatz}}\n{{absender.strasse}}\n{{absender.plzOrt}}\n{{absender.telefonZeile}}\n{{absender.email}}', size=18),
             align='right', after=480),
        para(run('{{absender.name}} · {{absender.strasse}} · {{absender.plzOrt}}', size=14, underline=True), after=60),
        para(run('{{empfaenger.anschrift}}'), after=720),
        para(run('{{absender.ort}}, {{datum}}'), align='right', after=360),
        para(k.an(run(f'{a["titel"]} gemäß {a["norm"]}', bold=True, size=26, color=AKZENT), H['vorbemerkung']), after=60),
        para(run('Betreuung für {{betreuter.name}}, geb. {{betreuter.geburtsdatum}} – Az. {{betreuter.aktenzeichen}}', bold=True),
             after=360),
        para(run('Sehr geehrte Damen und Herren,'), after=200),
        para(run(a['einleitung']), after=200),
    ]

    for typ, text, hinweis in gliederung(art):
        if typ in ('h1', 'h2'):
            r = run(text)
            teile.append(para(k.an(r, hinweis) if hinweis else r, style='Heading1' if typ == 'h1' else 'Heading2'))
        elif typ == 'text':
            teile.append(para(run('{{gespraech.%s}}' % text if text else ''), style='Berichtstext'))
        elif typ == 'daten':
            teile.append(daten_tabelle(art))
        elif typ == 'monat':
            teile.append(para(run('Regelmäßige monatliche Einnahmen und Ausgaben', bold=True, size=20), keep=True, after=60))
            teile.append(monats_tabellen())
        elif typ == 'vermoegen':
            teile.append(vermoegens_tabelle(*text))
        elif typ == 'herausgabe':
            teile.append(herausgabe_tabelle())
        elif typ == 'akte':
            teile.append(akte(*text))
        elif typ == 'kaestchen_titel':
            teile.append(para(run(text, bold=True), before=120, after=60, keep=True))
        elif typ == 'kaestchen':
            teile.append(kaestchen(text))
        elif typ == 'kaestchen_gespraech':
            teile.append(''.join(para(run('{{gespraech.kasten.%d}}' % i, size=28), run(' ' + o), after=40) for i, o in enumerate(text)))

    teile += [
        para(run('Mit freundlichen Grüßen'), before=360, after=840, keep=True),
        para(run('{{absender.name}}'), keep=True),
        para(run('rechtliche Betreuung'), after=360),
        para(run('Anlagen', bold=True), keep=True, after=60),
        kaestchen(a['anlagen']),
    ]

    sect = ('<w:sectPr><w:headerReference w:type="default" r:id="rId4"/><w:footerReference w:type="default" r:id="rId5"/>'
            '<w:footerReference w:type="first" r:id="rId5"/><w:pgSz w:w="11906" w:h="16838"/>'
            '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1418" w:header="567" w:footer="567" w:gutter="0"/>'
            '<w:titlePg/></w:sectPr>')
    doc = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document {W}><w:body>{"".join(teile)}{sect}</w:body></w:document>'

    kopf = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr {W}>'
            + para(run(f'{a["titel"]} · {{{{betreuter.name}}}} · Az. {{{{betreuter.aktenzeichen}}}}', size=16, color='6B6B6B'),
                   align='right') + '</w:hdr>')
    seite = lambda c: feld(c, run('1', size=16, color='6B6B6B'))
    fuss = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr {W}>'
            + para(run('Seite ', size=16, color='6B6B6B'), seite('PAGE'), run(' von ', size=16, color='6B6B6B'), seite('NUMPAGES'),
                   align='center') + '</w:ftr>')
    return doc, k.xml(), kopf, fuss

def zahlungen_dokument():
    """Übersicht laufende Zahlungen zum Stichtag (Anlage zu Bericht oder Antrag)."""
    k = Kommentare()
    l, r = 3000, 6638
    z = lambda a, b: zeile(zelle(run(a, bold=True, size=20), l, grau=True), zelle(run(b), r))
    teile = [
        para(k.an(run('Übersicht der laufenden Zahlungen', bold=True, size=30, color=AKZENT),
                  'Wird aus den Zahlungen der Person gefüllt (Stand: Datum des Dokuments bzw. Stichtag). Zahlungen pflegst du an '
                  'der Person im Panel „Zahlungen“; Änderungen als Folgezahlung erfassen. Die Summen sind Formeln '
                  '(nach Änderungen: Feld aktualisieren).'), after=60),
        para(run('Stand: {{stichtag}}', color='6B6B6B'), after=240),
        tabelle([z('Betreute Person', '{{betreuter.name}}, geb. {{betreuter.geburtsdatum}}'),
                 z('Aktenzeichen', '{{betreuter.aktenzeichen}}'),
                 z('Betreuer:in', '{{absender.name}}')], [l, r]),
        para(run('Einnahmen', bold=True, size=24, color=AKZENT), before=240, after=80, keep=True),
        zahlungs_tabelle('Einnahmen', 'einnahmen'),
        para(run('Ausgaben', bold=True, size=24, color=AKZENT), before=120, after=80, keep=True),
        zahlungs_tabelle('Ausgaben', 'ausgaben'),
        tabelle([zeile(zelle(run('Monatlicher Überschuss (+) / Fehlbetrag (–)', bold=True), 6838, grau=True),
                       zelle(para(run('{{zahlungen.saldo}} €', bold=True), align='right'), 2800, grau=True))], [6838, 2800]),
        para(run('Beträge „monatlich“ sind auf den Monat umgerechnet (z. B. Jahresbeitrag ÷ 12).', size=16, color='6B6B6B', italic=True)),
    ]
    sect = ('<w:sectPr><w:headerReference w:type="default" r:id="rId4"/><w:footerReference w:type="default" r:id="rId5"/>'
            '<w:pgSz w:w="11906" w:h="16838"/>'
            '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>')
    doc = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document {W}><w:body>{"".join(teile)}{sect}</w:body></w:document>'
    kopf = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr {W}>'
            + para(run('Laufende Zahlungen · {{betreuter.name}} · Stand {{stichtag}}', size=16, color='6B6B6B'), align='right') + '</w:hdr>')
    seite = lambda c: feld(c, run('1', size=16, color='6B6B6B'))
    fuss = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr {W}>'
            + para(run('Seite ', size=16, color='6B6B6B'), seite('PAGE'), run(' von ', size=16, color='6B6B6B'), seite('NUMPAGES'),
                   align='center') + '</w:ftr>')
    return doc, k.xml(), kopf, fuss

def vermoegen_dokument():
    """Vermögensverzeichnis nach § 1835 BGB zum Stichtag (Tag der Bestellung): Vermögen, Verbindlichkeiten, regelmäßige
    Einnahmen und Ausgaben (§ 1835 Abs. 1 Satz 2), Belege (Abs. 2), Versicherung der Richtigkeit und Vollständigkeit."""
    k = Kommentare()
    l, r = 3000, 6638
    z = lambda a, b: zeile(zelle(run(a, bold=True, size=20), l, grau=True), zelle(run(b), r))
    h = lambda t: para(run(t, bold=True, size=24, color=AKZENT), before=240, after=80, keep=True)
    teile = [
        para(k.an(run('Vermögensverzeichnis gemäß § 1835 BGB', bold=True, size=30, color=AKZENT),
                  'Wird aus dem Panel „Vermögen“ der Person gefüllt – je Posten der letzte Stand bis zum Stichtag. Im Briefdialog '
                  'als Stichtag den Tag der Bestellung wählen; für später hinzuerworbenes Vermögen (Abs. 1 Satz 3) ein '
                  'Nachtrags-Verzeichnis zum Tag des Erwerbs. „kein Stand“ heißt: zu diesem Posten fehlt noch ein Stand. '
                  'Die Summen sind Formeln (nach Änderungen: Feld aktualisieren).'), after=60),
        para(run('Stichtag: {{stichtag}}', color='6B6B6B'), after=240),
        tabelle([z('Betreute Person', '{{betreuter.name}}, geb. {{betreuter.geburtsdatum}}'),
                 z('Anschrift', '{{betreuter.anschrift}}'),
                 z('Aktenzeichen', '{{betreuter.aktenzeichen}}'),
                 z('Bestellt am', '{{betreuter.bestelltAm}}'),
                 z('Betreuer:in', '{{absender.name}}')], [l, r]),
        h('1. Vermögen'),
        posten_tabelle('Vermögen', 'vermoegen'),
        h('2. Verbindlichkeiten'),
        posten_tabelle('Verbindlichkeiten', 'verbindlichkeiten'),
        tabelle([zeile(zelle(run('Reinvermögen (Vermögen abzüglich Verbindlichkeiten)', bold=True), 6838, grau=True),
                       zelle(para(run('{{vermoegen.rein}} €', bold=True), align='right'), 2800, grau=True))], [6838, 2800]),
        h('3. Regelmäßige Einnahmen und Ausgaben (§ 1835 Abs. 1 Satz 2 BGB)'),
        zahlungs_tabelle('Einnahmen', 'einnahmen'),
        para(run(''), after=80),
        zahlungs_tabelle('Ausgaben', 'ausgaben'),
        h('4. Versicherung'),
        para(run('Ich versichere, dass die Angaben in diesem Vermögensverzeichnis richtig und vollständig sind. Die Angaben '
                 'sind durch die genannten Nachweise belegt (§ 1835 Abs. 2 BGB).'), style='Berichtstext'),
        para(run('{{absender.ort}}, {{datum}}'), before=480, after=840, keep=True),
        para(run('______________________________'), keep=True),
        para(run('{{absender.name}}, rechtliche Betreuung', size=18)),
    ]
    sect = ('<w:sectPr><w:headerReference w:type="default" r:id="rId4"/><w:footerReference w:type="default" r:id="rId5"/>'
            '<w:pgSz w:w="11906" w:h="16838"/>'
            '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>')
    doc = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document {W}><w:body>{"".join(teile)}{sect}</w:body></w:document>'
    kopf = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr {W}>'
            + para(run('Vermögensverzeichnis · {{betreuter.name}} · Az. {{betreuter.aktenzeichen}} · Stichtag {{stichtag}}',
                       size=16, color='6B6B6B'), align='right') + '</w:hdr>')
    seite = lambda c: feld(c, run('1', size=16, color='6B6B6B'))
    fuss = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr {W}>'
            + para(run('Seite ', size=16, color='6B6B6B'), seite('PAGE'), run(' von ', size=16, color='6B6B6B'), seite('NUMPAGES'),
                   align='center') + '</w:ftr>')
    return doc, k.xml(), kopf, fuss

def rechnung_dokument():
    """Rechnungslegung nach § 1865 BGB aus dem Haushaltsbuch: je Konto/Kasse Anfang, Einnahmen, Ausgaben, Umbuchungen, Ende und
    Kontostand; Einnahmen und Ausgaben nach Kategorien; Einzelaufstellung; Versicherung."""
    k = Kommentare()
    l, r = 3000, 6638
    z = lambda a, b: zeile(zelle(run(a, bold=True, size=20), l, grau=True), zelle(run(b), r))
    h = lambda t: para(run(t, bold=True, size=24, color=AKZENT), before=240, after=80, keep=True)
    kz = lambda t, w, rechts=False: zelle(run(t, bold=True, size=16), w, grau=True, rechts=rechts)
    ez = lambda t, w, rechts=False: zelle(run(t, size=16), w, rechts=rechts)
    fz = lambda t, w, rechts=False: zelle(run(t, bold=True, size=16), w, grau=True, rechts=rechts)
    kb = [2338, 1200, 1200, 1200, 1200, 1250, 1250]
    konten = tabelle([
        zeile(kz('Konto / Kasse', kb[0]), kz('Anfangsbestand', kb[1], True), kz('Einnahmen', kb[2], True), kz('Ausgaben', kb[3], True),
              kz('Umbuchungen', kb[4], True), kz('Endbestand', kb[5], True), kz('Kontostand lt. Nachweis', kb[6], True), kopf=True),
        zeile(zelle(para(run('{{rechnung.konten.bezeichnung}}', size=16)) + para(run('{{rechnung.konten.nummer}}', size=14, color='6B6B6B')), kb[0]),
              ez('{{rechnung.konten.anfang}}', kb[1], True), ez('{{rechnung.konten.einnahmen}}', kb[2], True),
              ez('{{rechnung.konten.ausgaben}}', kb[3], True), ez('{{rechnung.konten.umbuchungen}}', kb[4], True),
              ez('{{rechnung.konten.ende}}', kb[5], True), ez('{{rechnung.konten.kontostand}}', kb[6], True)),
        zeile(fz('Gesamt', kb[0]), fz('{{rechnung.anfang}}', kb[1], True), fz('{{rechnung.einnahmen.summe}}', kb[2], True),
              fz('{{rechnung.ausgaben.summe}}', kb[3], True), fz('{{rechnung.umbuchungen}}', kb[4], True), fz('{{rechnung.ende}}', kb[5], True),
              fz('', kb[6])),
    ], kb)
    gruppe = lambda titel, liste: tabelle([
        zeile(kz(titel, 7638), kz('Betrag (€)', 2000, True), kopf=True),
        zeile(ez('{{rechnung.%s.kategorie}}' % liste, 7638), ez('{{rechnung.%s.betrag}}' % liste, 2000, True)),
        zeile(fz(f'Summe {titel}', 7638), fz('{{rechnung.%s.summe}}' % liste, 2000, True)),
    ], [7638, 2000])
    eb = [1000, 1300, 1900, 2238, 1400, 900, 900]
    einzeln = tabelle([
        zeile(kz('Datum', eb[0]), kz('Konto', eb[1]), kz('Empfänger/Auftraggeber', eb[2]), kz('Verwendungszweck', eb[3]), kz('Kategorie', eb[4]),
              kz('Einnahme', eb[5], True), kz('Ausgabe', eb[6], True), kopf=True),
        zeile(*[ez('{{rechnung.buchungen.%s}}' % f, w, f in ('einnahme', 'ausgabe'))
                for f, w in zip(['datum', 'konto', 'gegenseite', 'zweck', 'kategorie', 'einnahme', 'ausgabe'], eb)]),
    ], eb)
    teile = [
        para(k.an(run('Rechnungslegung gemäß § 1865 BGB', bold=True, size=30, color=AKZENT),
                  'Wird aus dem Haushaltsbuch der Person gefüllt: Kontobewegungen der Girokonten und der Barkasse (und anderer Konten mit '
                  'Buchungen) im Zeitraum ein Jahr bis zum Stichtag (frühestens ab Bestellung). Anfangsbestand aus dem letzten Stand vor '
                  'Beginn; „Kontostand lt. Nachweis“ ist der Stand am Stichtag – bei einer Abweichung zum Endbestand fehlen Buchungen. '
                  'Umbuchungen zwischen eigenen Konten und der Barkasse sind weder Einnahme noch Ausgabe. Belege beifügen (§ 1865 Abs. 2 BGB).'),
             after=60),
        para(run('Rechnungszeitraum: {{rechnung.zeitraum}}', color='6B6B6B'), after=240),
        tabelle([z('Betreute Person', '{{betreuter.name}}, geb. {{betreuter.geburtsdatum}}'),
                 z('Aktenzeichen', '{{betreuter.aktenzeichen}}'),
                 z('Betreuer:in', '{{absender.name}}')], [l, r]),
        para(k.an(run('Prüfhinweise (vor dem Versand löschen):', bold=True, size=18, color='B00020'),
                  'Automatische Hinweise aus dem Haushaltsbuch – fehlende Kontostände, Abweichungen, Buchungen ohne Kategorie. Absatz vor dem '
                  'Versand löschen; ist er leer, ist alles stimmig.'), before=160),
        para(run('{{rechnung.hinweise}}', size=18, color='B00020'), after=120),
        h('1. Konten und Barkasse'),
        konten,
        h('2. Einnahmen'),
        gruppe('Einnahmen', 'einnahmen'),
        h('3. Ausgaben'),
        gruppe('Ausgaben', 'ausgaben'),
        h('4. Einzelaufstellung'),
        einzeln,
        h('5. Versicherung'),
        para(run('Ich versichere, dass die Angaben in dieser Rechnungslegung richtig und vollständig sind. Die Belege sind beigefügt '
                 'bzw. werden auf Anforderung vorgelegt.'), style='Berichtstext'),
        para(run('{{absender.ort}}, {{datum}}'), before=480, after=840, keep=True),
        para(run('______________________________'), keep=True),
        para(run('{{absender.name}}, rechtliche Betreuung', size=18)),
    ]
    sect = ('<w:sectPr><w:headerReference w:type="default" r:id="rId4"/><w:footerReference w:type="default" r:id="rId5"/>'
            '<w:pgSz w:w="11906" w:h="16838"/>'
            '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>')
    doc = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document {W}><w:body>{"".join(teile)}{sect}</w:body></w:document>'
    kopf = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr {W}>'
            + para(run('Rechnungslegung · {{betreuter.name}} · Az. {{betreuter.aktenzeichen}} · {{rechnung.zeitraum}}',
                       size=16, color='6B6B6B'), align='right') + '</w:hdr>')
    seite = lambda c: feld(c, run('1', size=16, color='6B6B6B'))
    fuss = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr {W}>'
            + para(run('Seite ', size=16, color='6B6B6B'), seite('PAGE'), run(' von ', size=16, color='6B6B6B'), seite('NUMPAGES'),
                   align='center') + '</w:ftr>')
    return doc, k.xml(), kopf, fuss

# Felder der Themenkarten (eine Quelle mit der Akte, Wunsch des Nutzers 15.12.2026: neue Stammdaten erscheinen auch im
# Stammblatt): je Bereich die Felder der Person und die Listen (Diagnosen …) in der Reihenfolge der Karten
_META = ZIEL.parent / 'files/custom/Espo/Modules/Betreuung/Resources'
STAMMBLATT = json.loads((_META / 'metadata/app/betreuungStammblatt.json').read_text(encoding='utf-8'))
FELDNAMEN = json.loads((_META / 'i18n/de_DE/Betreuter.json').read_text(encoding='utf-8'))['fields']
LISTEN = {a: (d['label'], d['platzhalter']) for a, d in
          json.loads((_META / 'metadata/app/betreuungAngaben.json').read_text(encoding='utf-8'))['arten'].items()}

def kartenfelder(bereich):
    """(Bezeichnung, Platzhalter) aller Felder und Listen der Karten eines Bereichs, jedes einmal."""
    b = next(x for x in STAMMBLATT['bereiche'] if x['name'] == bereich)
    zeilen = []
    for m in b['merkmale']:
        a = (b.get('angaben') or {}).get(m, {})
        zeilen += [(FELDNAMEN.get(f, f), '{{betreuter.%s}}' % f) for f in a.get('felder', [])]
        zeilen += [(LISTEN[l][0], '{{betreuter.%s}}' % LISTEN[l][1]) for l in a.get('listen', [])]
    return list(dict.fromkeys(zeilen))

# Stammblatt (Teil B des Formulars „Erstgespräch und Stammblatt“): Bereiche der Matrix mit Katalogzeilen
STAMMBLATT_BEREICHE = [('biografie', 'B2 Biografie und Lebenssituation'), ('sozial', 'B3 Soziales Netz und Tagesstruktur'),
                       ('gesundheit', 'B4 Gesundheit, Pflege, Teilhabe'), ('wohnen', 'B5 Wohnen'),
                       ('behoerden', 'B10 Behörden und Rechtliches'), ('vorsorge', 'B11 Vorsorge, Digitales, Post')]

def merkmal_tabelle(bereich):
    """Matrix eines Bereichs: eine Zeile je Merkmal (Katalog und eigene), DocxMerge wiederholt sie."""
    b = [2350, 1600, 1500, 1400, 1500, 1288]
    k = lambda t, w: zelle(run(t, bold=True, size=16), w, grau=True)
    kopf = zeile(k('Merkmal', b[0]), k('Ist-Stand', b[1]), k('Ressourcen / Selbst\u00adständigkeit', b[2]), k('Wunsch der Person', b[3]),
                 k('Ziel / Maßnahme', b[4]), k('Quelle / Status', b[5]), kopf=True)
    z = lambda f, w, bold=False: zelle(run('{{merkmale.%s.%s}}' % (bereich, f), size=16, bold=bold), w)
    # unter dem Merkmal die Beteiligten in den Rollen der Zeile („Rolle (Zusatz): Name“)
    # Quelle/Status, darunter „seit“ und die Nachweise (Dokumente)
    quelle = zelle(para(run('{{merkmale.%s.quelleStatus}}' % bereich, size=16))
                   + para(run('{{merkmale.%s.seit}}' % bereich, size=14, color='4A4A4A'))
                   + para(run('{{merkmale.%s.nachweise}}' % bereich, size=14, color='4A4A4A')), b[5])
    merkmal = zelle(para(run('{{merkmale.%s.merkmal}}' % bereich, size=16, bold=True))
                    + para(run('{{merkmale.%s.beteiligte}}' % bereich, size=14, color='4A4A4A')), b[0])
    return tabelle([kopf, zeile(merkmal, z('istStand', b[1]), z('ressourcen', b[2]), z('wunsch', b[3]),
                                z('ziel', b[4]), quelle)], b)

def beteiligte_tabelle():
    """Beteiligte mit Rolle in der Akte (Zusatz als Qualifier), Kontakt, Aktenzeichen, informiert/Rückmeldung."""
    b = [2300, 2300, 2100, 1400, 1538]
    k = lambda t, w: zelle(run(t, bold=True, size=16), w, grau=True)
    z = lambda f, w: zelle(run('{{beteiligte.%s}}' % f, size=16), w)
    kontakt = zelle(para(run('{{beteiligte.telefon}}', size=16)) + para(run('{{beteiligte.email}}', size=14, color='4A4A4A')), b[2])
    info = zelle(para(run('{{beteiligte.informiertAm}}', size=16)) + para(run('{{beteiligte.rueckmeldungAm}}', size=14, color='4A4A4A')), b[4])
    return tabelle([zeile(k('Rolle in der Akte', b[0]), k('Name', b[1]), k('Telefon / E-Mail', b[2]), k('Aktenzeichen', b[3]),
                          k('Informiert / Rückmeldung', b[4]), kopf=True),
                    zeile(z('rolleZusatz', b[0]), z('name', b[1]), kontakt, z('aktenzeichen', b[3]), info)], b)

def finanz_teile(h):
    """B7–B9 des Stammblatts aus Zahlungen, Vermögen, bis-Feldern und Aufgaben „Vermögenssicherung“ (Tools/Finanzen/Finanzblatt)."""
    k = lambda t, w: zelle(run(t, bold=True, size=16), w, grau=True)
    liste = lambda name, felder, breiten: zeile(*[zelle(run('{{%s.%s}}' % (name, f), size=16), w) for f, w in zip(felder, breiten)])
    tab = lambda name, kopf, felder, breiten: tabelle([zeile(*[k(t, w) for t, w in zip(kopf, breiten)], kopf=True),
                                                     liste(name, felder, breiten)], breiten)
    b7 = [2000, 1500, 1700, 1400, 1300, 1738]
    b7a = [3000, 1300, 1300, 4038]
    b7b = [2600, 1800, 1400, 3838]
    b7c = [4400, 1400, 3838]
    b8 = [1900, 1300, 1600, 1700, 1000, 2138]
    b9 = [2200, 2300, 1600, 1900, 1638]
    return [
        h('B7 Konten und Vermögen (Grundlage für das Vermögensverzeichnis, § 1835 BGB)',
          'Aus „Konten und Vermögen“ (Reiter Finanzen): Stand zum Stichtag, Zugriff/Vollmachten, P-Konto, Nachweis am Stand.'),
        tab('b7', ['Vermögenswert', 'Art', 'Institut', 'Nummer', 'Stand / Stichtag', 'Zugriff, Vollmachten'],
            ['name', 'art', 'institut', 'nummer', 'stand', 'zugriff'], b7),
        para(run('Mit prüfen: Bargeld, Wertgegenstände, Schließfach, Grundbesitz, Erbschaften, Forderungen, Bausparverträge, '
                 'Lebensversicherungen.', size=16, color='6B6B6B'), after=60),
        h('B7a Monatliche Einnahmen und Ausgaben', 'Aus den laufenden Zahlungen, je Position (Feld „Position“ der Zahlung) auf den Monat umgerechnet.'),
        tabelle([zeile(k('Position', b7a[0]), k('Einnahme €', b7a[1]), k('Ausgabe €', b7a[2]), k('Zahlweg, Fälligkeit', b7a[3]), kopf=True),
                 liste('b7a', ['position', 'einnahme', 'ausgabe', 'zahlweg'], b7a),
                 zeile(k('Summe', b7a[0]), zelle(run('{{b7a.einnahmen}}', bold=True, size=16), b7a[1]),
                       zelle(run('{{b7a.ausgaben}}', bold=True, size=16), b7a[2]), zelle(run('', size=16), b7a[3]))], b7a),
        h('B7b Befreiungen und Ermäßigungen', 'Aus den Themenkarten (befreit bis, Ausweis gültig bis) und den Ablauf-Aufgaben.'),
        tab('b7b', ['Art', 'Stand', 'Gültig bis', 'Antrag / nächster Schritt'], ['art', 'stand', 'bis', 'schritt'], b7b),
        h('B7c Sicherung des Vermögens', 'Aus den Aufgaben „Vermögenssicherung“ (entstehen mit „Bestellt am“ bei Vermögenssorge); Ergebnis aus der Aufgabe.'),
        tab('b7c', ['Prüfpunkt', 'Erledigt am', 'Ergebnis'], ['pruefpunkt', 'erledigt', 'ergebnis'], b7c),
        h('B8 Schulden', 'Verbindlichkeiten aus „Konten und Vermögen“ mit Aktenzeichen, Stand, Titel/Pfändung, Rate und nächstem Schritt.'),
        tab('b8', ['Gläubiger', 'Aktenzeichen', 'Forderung, Stand', 'Titel / Pfändung', 'Rate', 'Nächster Schritt'],
            ['glaeubiger', 'aktenzeichen', 'forderung', 'titel', 'rate', 'naechsterSchritt'], b8),
        para(run('Schuldnerberatung: {{betreuter.schuldnerberatung}} {{betreuter.schuldnerberatungBei}}', size=16), after=60),
        h('B9 Versicherungen und Verträge', 'Ausgaben der Positionen Versicherungen, Mitgliedschaften/Abonnements, Telefon/Internet '
          'und alle mit Vertragsnummer oder Kündigungsfrist.'),
        tab('b9', ['Versicherung / Vertrag', 'Anbieter, Nummer', 'Beitrag', 'Kündigungsfrist', 'Behalten / prüfen'],
            ['vertrag', 'anbieter', 'beitrag', 'kuendigungsfrist', 'bewertung'], b9),
    ]

def stammblatt_dokument():
    """Stammblatt zur Person, vorbefüllt aus der Akte (Felder der Person und Stammblatt-Merkmale)."""
    k = Kommentare()
    l, r = 3600, 6038
    z = lambda a, b: zeile(zelle(run(a, bold=True, size=18), l, grau=True), zelle(run(b, size=18), r))
    h = lambda t, hinweis=None: para(k.an(run(t), hinweis) if hinweis else run(t), style='Heading2')
    teile = [
        para(k.an(run('Stammblatt', bold=True, size=36, color=AKZENT),
                  'Wird aus der Akte gefüllt: Felder der Person (Reiter Allgemein, Person & Wünsche, Gesundheit & Vorsorge, Wohnen) '
                  'und die Stammblatt-Merkmale der Bereiche. Ergänzungen besser in der Akte erfassen und das Stammblatt neu '
                  'erzeugen. Quelle: P = Person · D = Dokument · Dr = Dritte · B = eigene Beobachtung; Status: ✓ bestätigt · '
                  '? offen · „nicht erforderlich“ ausgeschrieben.'), after=40),
        para(run('Rechtliche Betreuung · vertraulich · Stand {{datum}}', color='6B6B6B', size=18), after=200),
        h('B1 Basisdaten'),
        tabelle([z('Name', '{{betreuter.name}}'), z('Geburtsname', '{{betreuter.geburtsname}}'),
                 z('Geburtsdatum', '{{betreuter.geburtsdatum}}'), z('Geburtsort', '{{betreuter.geburtsort}}'),
                 z('Anschrift', '{{betreuter.anschrift}}'), z('Tatsächlicher Aufenthalt', '{{betreuter.aufenthalt}}'),
                 z('Telefon', '{{betreuter.phoneNumber}}'), z('E-Mail', '{{betreuter.emailAddress}}'),
                 z('Familienstand', '{{betreuter.familienstand}}'), z('Kinder', '{{betreuter.kinder}}'),
                 z('Staatsangehörigkeit', '{{betreuter.staatsangehoerigkeit}}'),
                 z('Weitere Staatsangehörigkeiten', '{{betreuter.weitereStaatsangehoerigkeiten}}'),
                 z('Krankenversichertennummer', '{{betreuter.krankenversichertennummer}}'),
                 z('Rentenversicherungsnummer', '{{betreuter.rentenversicherungsnummer}}'), z('Steuer-ID', '{{betreuter.steuerId}}'),
                 z('Religionszugehörigkeit', '{{betreuter.religion}}')], [l, r]),
        h('B1a Betreuungsverfahren'),
        tabelle([z('Gericht', '{{gericht.name}}'), z('Aktenzeichen', '{{betreuter.aktenzeichen}}'),
                 z('Bestellt am', '{{betreuter.bestelltAm}}'), z('Betreuungsart', '{{betreuter.betreuungsart}}'),
                 z('Aufgabenbereiche', '{{betreuter.aufgabenkreise}}'),
                 z('Einwilligungsvorbehalt', '{{betreuter.einwilligungsvorbehalt}}'),
                 z('Überprüfung bis', '{{betreuter.ueberpruefungBis}}'),
                 z('Richter/in', '{{betreuter.richter}}'), z('Rechtspfleger/in', '{{betreuter.rechtspfleger}}'),
                 z('Verhinderungs- / Vorbetreuung', '{{betreuter.vorbetreuung}}'),
                 z('Verfahrenspfleger/in', '{{betreuter.verfahrenspfleger}}'),
                 z('Sachverständigengutachten vom', '{{betreuter.gutachtenAm}}'), z('Sozialbericht vom', '{{betreuter.sozialberichtAm}}'),
                 z('Betreuerausweis erhalten am', '{{betreuter.betreuerausweisAm}}')], [l, r]),
        h('Beteiligte', 'Institutionen und Kontaktpersonen mit ihrer Rolle in dieser Akte (Allgemein, Listen Institutionen/Kontaktpersonen).'),
        beteiligte_tabelle(),
    ]
    for bereich, titel in STAMMBLATT_BEREICHE:
        if bereich == 'behoerden':
            teile += finanz_teile(h)
        teile.append(h(titel))
        felder = kartenfelder(bereich)
        if felder:
            teile.append(tabelle([z(f[0][:1].upper() + f[0][1:], f[1]) for f in felder], [l, r]))
            teile.append(para(run(''), after=60))
        teile.append(merkmal_tabelle(bereich))
    # Eigene Felder (Vorlagen → Eigene Felder): eine Zeile je Feld, ohne eigene Felder entfällt die Zeile
    b = [2600, 3000, 4038]
    kk = lambda t, w: zelle(run(t, bold=True, size=16), w, grau=True)
    zz = lambda f, w: zelle(run('{{eigeneFelder.%s}}' % f, size=16), w)
    teile += [h('Eigene Felder', 'Felder, die das Büro unter Vorlagen → Eigene Felder ergänzt hat, mit ihrer Themenkarte.'),
              tabelle([zeile(kk('Themenkarte / Zeile', b[0]), kk('Feld', b[1]), kk('Eintrag', b[2]), kopf=True),
                       zeile(zelle(para(run('{{eigeneFelder.bereich}}', size=16)) + para(run('{{eigeneFelder.merkmal}}', size=14, color='4A4A4A')), b[0]),
                             zz('label', b[1]), zz('wert', b[2]))], b)]
    sect = ('<w:sectPr><w:headerReference w:type="default" r:id="rId4"/><w:footerReference w:type="default" r:id="rId5"/>'
            '<w:pgSz w:w="11906" w:h="16838"/>'
            '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>')
    doc = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document {W}><w:body>{"".join(teile)}{sect}</w:body></w:document>'
    kopf = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr {W}>'
            + para(run('Stammblatt · {{betreuter.name}} · Akte {{betreuter.aktennummer}} · vertraulich', size=16, color='6B6B6B'),
                   align='right') + '</w:hdr>')
    seite = lambda c: feld(c, run('1', size=16, color='6B6B6B'))
    fuss = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr {W}>'
            + para(run('Seite ', size=16, color='6B6B6B'), seite('PAGE'), run(' von ', size=16, color='6B6B6B'), seite('NUMPAGES'),
                   align='center') + '</w:ftr>')
    return doc, k.xml(), kopf, fuss

def notfall_dokument():
    """Notfallübersicht: eine Seite, getrennt aufzubewahren (Formular „Erstgespräch und Stammblatt“)."""
    k = Kommentare()
    l, r = 3600, 6038
    z = lambda a, b: zeile(zelle(run(a, bold=True, size=20), l, grau=True), zelle(run(b, size=20), r))
    teile = [
        para(k.an(run('Notfallübersicht', bold=True, size=36, color=AKZENT),
                  'Aus der Akte gefüllt: Notfallkontakte, Hausarzt, Fachärzte, Krankenkasse und Pflegedienst aus den Beteiligten '
                  '(Rolle in der Akte unter Allgemein, Häkchen „Notfallkontakt“ bzw. Rolle), Diagnosen (notfallrelevant), Medikamente, Allergien, '
                  'Vorsorge und Schlüssel aus den Feldern der Person. Getrennt aufbewahren, z. B. bei der Person oder in der Einrichtung.'),
             after=40),
        para(run('Getrennt aufzubewahren · Stand {{datum}}', color='6B6B6B', size=18), after=240),
        tabelle([
            z('Name, Geburtsdatum', '{{betreuter.name}}, geb. {{betreuter.geburtsdatum}}'),
            z('Anschrift', '{{betreuter.anschrift}}'),
            z('Rechtliche Betreuung', '{{absender.name}}\n{{absender.telefonZeile}}\n{{absender.email}}'),
            z('Aufgabenbereiche', '{{betreuter.aufgabenkreise}}'),
            z('Kontaktpersonen im Notfall', '{{notfallkontakte.text}}'),
            z('Hausarzt', '{{rolle.hausarzt}}'),
            z('Fachärzte', '{{rolle.facharzt}}'),
            z('Krankenkasse', '{{rolle.krankenkasse}}'),
            z('Versichertennummer', '{{betreuter.krankenversichertennummer}}'),
            z('Diagnosen (notfallrelevant)', '{{betreuter.notfallDiagnosen}}'),
            z('Medikamente', '{{betreuter.medikamente}}\nMedikationsplan vom {{betreuter.medikationsplanAm}} · Apotheke: {{rolle.apotheke}}'),
            z('Allergien, Unverträglichkeiten', '{{betreuter.allergien}}'),
            z('Patientenverfügung', '{{betreuter.patientenverfuegung}}\n{{betreuter.patientenverfuegungOrt}}'),
            z('Vorsorgevollmacht', '{{betreuter.vorsorgevollmacht}}\n{{betreuter.vorsorgevollmachtOrt}}'),
            z('Pflegedienst', '{{rolle.pflegedienst}}'),
            z('Krisenplan, Klinik', '{{betreuter.krisenplan}} · {{rolle.krankenhaus}}'),
            z('Hausnotruf, Schlüssel', '{{rolle.hausnotruf}}\n{{betreuter.schluessel}}'),
            z('Zu versorgen (Kinder, Angehörige, Haustiere)', '{{betreuter.zuVersorgen}}'),
        ], [l, r]),
    ]
    sect = ('<w:sectPr><w:headerReference w:type="default" r:id="rId4"/><w:footerReference w:type="default" r:id="rId5"/>'
            '<w:pgSz w:w="11906" w:h="16838"/>'
            '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>')
    doc = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document {W}><w:body>{"".join(teile)}{sect}</w:body></w:document>'
    kopf = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr {W}>'
            + para(run('Notfallübersicht · {{betreuter.name}} · vertraulich', size=16, color='6B6B6B'), align='right') + '</w:hdr>')
    fuss = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr {W}>'
            + para(run('Im Notfall bitte die rechtliche Betreuung informieren: {{absender.telefonZeile}}', size=16, color='6B6B6B'),
                   align='center') + '</w:ftr>')
    return doc, k.xml(), kopf, fuss

def erstgespraech_dokument():
    """Erstgespräch (Formular „Erstgespräch und Stammblatt“, Teil A und C), aus der Akte und dem Termin „Erstgespräch“."""
    k = Kommentare()
    l, r = 3600, 6038
    z = lambda a, b: zeile(zelle(run(a, bold=True, size=18), l, grau=True), zelle(run(b, size=18), r))
    h1 = lambda t, hinweis=None: para(k.an(run(t), hinweis) if hinweis else run(t), style='Heading1')
    h2 = lambda t, hinweis=None: para(k.an(run(t), hinweis) if hinweis else run(t), style='Heading2')
    kopfzelle = lambda t, w: zelle(run(t, bold=True, size=16), w, grau=True)
    listenzeile = lambda liste, felder, breiten: zeile(*[zelle(run('{{%s.%s}}' % (liste, f), size=16), w) for f, w in zip(felder, breiten)])
    b4 = [3600, 1700, 4338]
    b5 = [3000, 1500, 1700, 1700, 1738]
    b3 = [4600, 1600, 2000, 1438]
    teile = [
        para(k.an(run('Erstgespräch', bold=True, size=36, color=AKZENT),
                  'Aus der Akte gefüllt: Eckdaten der Person, Sicht der Person und Absprachen (Person & Wünsche) sowie der Termin '
                  '„Erstgespräch“ (Menü ▾ an der Person → Erstgespräch) mit Ankommen und Akutcheck; Teil C aus den Beteiligten '
                  '(informiert/Rückmeldung), Genehmigungen und Fristen. Erfasst wird nur, was für die angeordneten Aufgabenbereiche '
                  'erforderlich ist.'), after=40),
        para(run('Rechtliche Betreuung · vertraulich · Stand {{datum}}', color='6B6B6B', size=18), after=200),
        h1('Teil A – Erstgespräch'),
        h2('A1 Eckdaten'),
        tabelle([z('Name der betreuten Person', '{{betreuter.name}}'),
                 z('Datum, Ort, Dauer', '{{erstgespraech.datum}}, {{erstgespraech.ort}}, {{erstgespraech.dauer}}'),
                 z('Weitere Anwesende (auf wessen Wunsch?)', '{{erstgespraech.anwesende}}'),
                 z('Gericht / Aktenzeichen', '{{gericht.name}} / {{betreuter.aktenzeichen}}'),
                 z('Datum der Bestellung', '{{betreuter.bestelltAm}}'),
                 z('Anfangsbericht fällig (3 Monate, § 1863 Abs. 1 BGB)', '{{erstgespraech.anfangsberichtFaellig}}'),
                 z('Überprüfung der Betreuung bis', '{{betreuter.ueberpruefungBis}}'),
                 z('Aufgabenbereiche (laut Beschluss)', '{{betreuter.aufgabenkreise}}'),
                 z('Einwilligungsvorbehalt', '{{betreuter.einwilligungsvorbehalt}}'),
                 z('Verständigung', '{{betreuter.verstaendigung}} {{betreuter.sprache}}')], [l, r]),
        h2('A2 Ankommen'),
        para(run('{{erstgespraech.ankommen}}', size=18), after=60),
        h2('A3 Sicht der Person (§ 1821 Abs. 2 BGB)'),
        tabelle([zeile(kopfzelle('Frage', l), kopfzelle('Antwort in den Worten der Person', r), kopf=True)]
                + [z(f, '{{betreuter.%s}}' % p) for f, p in [
                    ('Was läuft in Ihrem Leben gerade gut?', 'sichtGut'), ('Was belastet Sie im Moment am meisten?', 'sichtBelastung'),
                    ('Was können Sie gut? Was erledigen Sie selbst?', 'sichtKoennen'), ('Was soll so bleiben, wie es ist?', 'sichtBleiben'),
                    ('Wobei wünschen Sie sich Unterstützung?', 'sichtUnterstuetzung'), ('Wo möchten Sie keine Einmischung?', 'sichtKeineEinmischung'),
                    ('Wer ist Ihnen wichtig? Wen soll ich einbeziehen, wen nicht?', 'sichtPersonen'),
                    ('Wie denken Sie über die Betreuung? Was erwarten Sie von mir?', 'sichtBetreuung')]], [l, r]),
        h2('A4 Akutcheck', 'Je Thema mit Handlungsbedarf steht in der Akte eine Aufgabe (Aufgabenart „Akutcheck“).'),
        tabelle([zeile(kopfzelle('Thema', b4[0]), kopfzelle('Handlungsbedarf', b4[1]), kopfzelle('Nächster Schritt / Frist', b4[2]), kopf=True),
                 listenzeile('akutcheck', ['thema', 'bedarf', 'schritt'], b4)], b4),
        h2('A5 Absprachen zum Abschluss'),
        tabelle([z('Erreichbarkeit und bevorzugte Kontaktform', '{{betreuter.erreichbarkeit}}'),
                 z('Häufigkeit und Ort der Kontakte', '{{betreuter.kontaktvereinbarung}}'),
                 z('Was erledige ich bis wann?', '{{erstgespraech.zusagen}}'),
                 z('Was übernimmt die Person selbst?', '{{betreuter.selbstUebernimmt}}'),
                 z('Mein persönlicher Eindruck (Beobachtung, getrennt von Deutung)', '{{erstgespraech.eindruck}}')], [l, r]),
        h1('Teil C – Erstmaßnahmen und Fristen'),
        h2('C1 Informierte Stellen', 'Aus den Beteiligten: Rolle in der Akte mit „informiert am“ und „Rückmeldung am“.'),
        beteiligte_tabelle(),
        h2('C2 Genehmigungsbedarf und Anzeigepflichten', 'Aus dem Panel Genehmigungen (Wohnraum § 1833, ärztliche Maßnahmen § 1829, '
           'Unterbringung und freiheitsentziehende Maßnahmen § 1831, sonstige Rechtsgeschäfte).'),
        tabelle([zeile(*[kopfzelle(t, w) for t, w in zip(['Genehmigung', 'Stand', 'beantragt am', 'erteilt am', 'gültig bis'], b5)], kopf=True),
                 listenzeile('genehmigungen', ['art', 'status', 'beantragtAm', 'erteiltAm', 'gueltigBis'], b5)], b5),
        h2('C3 Fristen'),
        tabelle([zeile(*[kopfzelle(t, w) for t, w in zip(['Frist', 'Fällig am', 'Zuständig', 'Erledigt am'], b3)], kopf=True),
                 listenzeile('erstfristen', ['frist', 'faellig', 'zustaendig', 'erledigt'], b3)], b3),
    ]
    sect = ('<w:sectPr><w:headerReference w:type="default" r:id="rId4"/><w:footerReference w:type="default" r:id="rId5"/>'
            '<w:pgSz w:w="11906" w:h="16838"/>'
            '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>')
    doc = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document {W}><w:body>{"".join(teile)}{sect}</w:body></w:document>'
    kopf = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr {W}>'
            + para(run('Erstgespräch · {{betreuter.name}} · Akte {{betreuter.aktennummer}} · vertraulich', size=16, color='6B6B6B'),
                   align='right') + '</w:hdr>')
    seite = lambda c: feld(c, run('1', size=16, color='6B6B6B'))
    fuss = (f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr {W}>'
            + para(run('Seite ', size=16, color='6B6B6B'), seite('PAGE'), run(' von ', size=16, color='6B6B6B'), seite('NUMPAGES'),
                   align='center') + '</w:ftr>')
    return doc, k.xml(), kopf, fuss

STYLES = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    f'<w:styles {W}>'
    '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial" w:eastAsia="Arial"/>'
    '<w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="de-DE"/></w:rPr></w:rPrDefault>'
    '<w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
    '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
    '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/>'
    '<w:next w:val="Berichtstext"/><w:qFormat/><w:pPr><w:keepNext/><w:keepLines/>'
    f'<w:pBdr><w:bottom w:val="single" w:sz="6" w:space="2" w:color="{AKZENT}"/></w:pBdr>'
    '<w:spacing w:before="360" w:after="120"/><w:outlineLvl w:val="0"/></w:pPr>'
    f'<w:rPr><w:b/><w:color w:val="{AKZENT}"/><w:sz w:val="26"/><w:szCs w:val="26"/></w:rPr></w:style>'
    '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/>'
    '<w:next w:val="Berichtstext"/><w:qFormat/><w:pPr><w:keepNext/><w:keepLines/>'
    '<w:spacing w:before="220" w:after="60"/><w:outlineLvl w:val="1"/></w:pPr>'
    '<w:rPr><w:b/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:style>'
    '<w:style w:type="paragraph" w:customStyle="1" w:styleId="Berichtstext"><w:name w:val="Berichtstext"/>'
    '<w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:spacing w:after="120"/><w:jc w:val="both"/></w:pPr></w:style>'
    '<w:style w:type="character" w:styleId="CommentReference"><w:name w:val="annotation reference"/>'
    '<w:rPr><w:sz w:val="16"/></w:rPr></w:style>'
    '</w:styles>')

class Fest:
    """Schreibt Zip-Einträge mit fester Zeit: gleicher Inhalt ergibt dieselbe Datei (MD5 für Migration/Vorlagen)."""
    def __init__(self, z):
        self.z = z

    def writestr(self, name, daten):
        info = zipfile.ZipInfo(name, date_time=(2026, 1, 1, 0, 0, 0))
        info.compress_type = zipfile.ZIP_DEFLATED
        self.z.writestr(info, daten)

def schreiben(art):
    doc, kommentare, kopf, fuss = {'zahlungen': zahlungen_dokument, 'vermoegen': vermoegen_dokument, 'rechnung': rechnung_dokument, 'stammblatt': stammblatt_dokument,
                                     'notfall': notfall_dokument, 'erstgespraech': erstgespraech_dokument}.get(art, lambda: dokument(art))()
    ct = 'application/vnd.openxmlformats-officedocument.wordprocessingml'
    rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'
    with zipfile.ZipFile(ZIEL / f'bericht-{art}.docx', 'w', zipfile.ZIP_DEFLATED) as zz:
        z = Fest(zz)
        z.writestr('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            '<Default Extension="xml" ContentType="application/xml"/>'
            f'<Override PartName="/word/document.xml" ContentType="{ct}.document.main+xml"/>'
            f'<Override PartName="/word/styles.xml" ContentType="{ct}.styles+xml"/>'
            f'<Override PartName="/word/comments.xml" ContentType="{ct}.comments+xml"/>'
            f'<Override PartName="/word/header1.xml" ContentType="{ct}.header+xml"/>'
            f'<Override PartName="/word/footer1.xml" ContentType="{ct}.footer+xml"/>'
            '</Types>')
        z.writestr('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            f'<Relationship Id="rId1" Type="{rel}/officeDocument" Target="word/document.xml"/></Relationships>')
        z.writestr('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            f'<Relationship Id="rId1" Type="{rel}/styles" Target="styles.xml"/>'
            f'<Relationship Id="rId3" Type="{rel}/comments" Target="comments.xml"/>'
            f'<Relationship Id="rId4" Type="{rel}/header" Target="header1.xml"/>'
            f'<Relationship Id="rId5" Type="{rel}/footer" Target="footer1.xml"/>'
            '</Relationships>')
        z.writestr('word/document.xml', doc)
        z.writestr('word/styles.xml', STYLES)
        z.writestr('word/comments.xml', kommentare)
        z.writestr('word/header1.xml', kopf)
        z.writestr('word/footer1.xml', fuss)
    print(ZIEL / f'bericht-{art}.docx')

for art in [*ARTEN, 'zahlungen', 'vermoegen', 'rechnung', 'stammblatt', 'notfall', 'erstgespraech']:
    schreiben(art)
