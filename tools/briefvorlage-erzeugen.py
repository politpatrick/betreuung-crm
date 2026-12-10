#!/usr/bin/env python3
# Erzeugt src/scripts/briefvorlage-standard.docx (DIN-5008-Brief mit Platzhaltern).
# Aufruf: python3 tools/briefvorlage-erzeugen.py
# SPDX-License-Identifier: AGPL-3.0-or-later
import pathlib, zipfile
from xml.sax.saxutils import escape

ZIEL = pathlib.Path(__file__).resolve().parent.parent / 'src/scripts/briefvorlage-standard.docx'

def run(text, bold=False, size=None, underline=False):
    rpr = ''.join([
        '<w:b/>' if bold else '',
        '<w:u w:val="single"/>' if underline else '',
        f'<w:sz w:val="{size}"/><w:szCs w:val="{size}"/>' if size else '',
    ])
    parts = escape(text).split('\n')
    inner = '<w:br/>'.join(f'<w:t xml:space="preserve">{p}</w:t>' for p in parts)
    return f'<w:r><w:rPr>{rpr}</w:rPr>{inner}</w:r>'

def para(*runs, align=None, after=0, before=0):
    ppr = f'<w:spacing w:before="{before}" w:after="{after}"/>' + (f'<w:jc w:val="{align}"/>' if align else '')
    return f'<w:p><w:pPr>{ppr}</w:pPr>{"".join(runs)}</w:p>'

body = ''.join([
    # Briefkopf rechts
    para(run('{{absender.name}}', bold=True, size=26), align='right'),
    para(run('{{absender.zusatz}}\n{{absender.strasse}}\n{{absender.plzOrt}}\n{{absender.telefonZeile}}\n{{absender.email}}', size=18),
         align='right', after=480),
    # Rücksendeangabe und Anschrift (Anschriftfeld DIN 5008)
    para(run('{{absender.name}} · {{absender.strasse}} · {{absender.plzOrt}}', size=14, underline=True), after=60),
    para(run('{{empfaenger.anschrift}}'), after=720),
    # Bezugszeichen
    para(run('{{absender.ort}}, {{datum}}'), align='right', after=360),
    para(run('{{betreff}}', bold=True), after=60),
    para(run('Betreuung für {{betreuter.name}}, geb. {{betreuter.geburtsdatum}}')),
    para(run('Aktenzeichen: {{betreuter.aktenzeichen}}'), after=360),
    para(run('Sehr geehrte Damen und Herren,'), after=240),
    para(run('{{brief.text}}'), after=240),   # Text des Serienbriefs; beim Einzelbrief leer
    para(run('Mit freundlichen Grüßen'), after=720),
    para(run('{{absender.name}}')),
    para(run('rechtliche Betreuung')),
])

document = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
    + body +
    '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
    '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1418" w:header="709" w:footer="709" w:gutter="0"/>'
    '</w:sectPr></w:body></w:document>')

styles = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
    '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>'
    '<w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="de-DE"/></w:rPr></w:rPrDefault>'
    '<w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
    '</w:styles>')

content_types = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    '<Default Extension="xml" ContentType="application/xml"/>'
    '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
    '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
    '</Types>')

rels = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
    '</Relationships>')

doc_rels = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
    '</Relationships>')

with zipfile.ZipFile(ZIEL, 'w', zipfile.ZIP_DEFLATED) as z:
    z.writestr('[Content_Types].xml', content_types)
    z.writestr('_rels/.rels', rels)
    z.writestr('word/document.xml', document)
    z.writestr('word/_rels/document.xml.rels', doc_rels)
    z.writestr('word/styles.xml', styles)
print(ZIEL)
