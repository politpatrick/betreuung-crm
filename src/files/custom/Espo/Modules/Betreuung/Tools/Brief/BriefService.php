<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Brief;

use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Rechnungslegung;
use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Adressbuch\Anschrift;
use Espo\Modules\Betreuung\Tools\Angaben\Angaben;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Erstgespraech\Erstgespraech;
use Espo\Modules\Betreuung\Tools\Finanzen\Finanzblatt;
use Espo\Modules\Betreuung\Tools\Formulare\Formulare;
use Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Briefe aus Vorlagen: Auswahl für den Dialog „Neues Dokument“ (Vorlagen, Absender, Empfänger) und das Erzeugen
 * des Dokuments – Word-Vorlage mit Platzhaltern + Daten der betreuten Person bzw. leeres Dokument. Bearbeitet wird
 * es danach in ONLYOFFICE (OnlyofficeService).
 */
class BriefService
{
    public const VORLAGE = 'BetreuungBriefvorlage';

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
        private DocxMerge $merge,
        private Anschrift $anschrift,
        private Berichtsdaten $berichtsdaten,
        private Feldwerte $feldwerte,
        private Stammblatt $stammblatt,
        private Beteiligte $beteiligte,
        private Angaben $angaben,
        private Erstgespraech $erstgespraech,
        private Finanzblatt $finanzblatt,
        private Rueckfragen $rueckfragen,
        private Absenderprofile $absenderprofile,
        private Formulare $formulare,
        private Rechnungslegung $rechnungslegung,
    ) {}

    /**
     * Für das Formular „Brief schreiben“: Vorlagen, mögliche Absender und Empfänger.
     *
     * @throws Forbidden
     * @throws NotFound
     */
    public function briefOptionen(string $betreuterId, ?string $vorgangId = null): stdClass
    {
        $p = $this->lesbar('Betreuter', $betreuterId);
        $eintrag = fn (Entity $e, string $label) => ['id' => $e->getEntityType() . ':' . $e->getId(), 'name' => "$label: " . $e->get('name')];
        $empfaenger = [$eintrag($p, 'Betreute Person')];
        $vorgang = $vorgangId ? $this->lesbar('Case', $vorgangId) : null;
        $repo = fn (string $typ) => $this->entityManager->getRDBRepository($typ);

        // Organisationen von Person (Gericht, Institutionen) und Vorgang – jeweils mit Einheiten und Ansprechpartnern
        $organisationen = [];

        foreach (array_filter([$p->get('betreuungsgerichtId'), $vorgang?->get('accountId')]) as $id) {
            $organisationen[$id] = $this->entityManager->getEntityById('Account', $id);
        }

        foreach ($repo('Betreuter')->getRelation($p, 'institutionen')->find() as $a) {
            $organisationen[$a->getId()] = $a;
        }

        foreach (array_filter($organisationen) as $org) {
            if (!$this->acl->checkEntityRead($org)) {
                continue;
            }

            $istGericht = $org->getId() === $p->get('betreuungsgerichtId');
            $empfaenger[] = $eintrag($org, $istGericht ? 'Gericht' : 'Institution');
            $einheiten = iterator_to_array($repo('Account')->where(['uebergeordnetId' => $org->getId()])->order('name')->find());

            foreach ($einheiten as $einheit) {
                if ($this->acl->checkEntityRead($einheit)) {
                    $empfaenger[] = ['id' => 'Account:' . $einheit->getId(), 'name' => 'Institution: ' . $einheit->get('name')];
                }
            }

            foreach ([$org, ...$einheiten] as $stelle) {
                foreach ($repo('Contact')->where(['accountId' => $stelle->getId()])->order('lastName')->find() as $k) {
                    if ($this->acl->checkEntityRead($k)) {
                        $empfaenger[] = ['id' => 'Contact:' . $k->getId(), 'name' => 'Ansprechpartner: ' . $k->get('name') . ' (' . $stelle->get('name') . ')'];
                    }
                }
            }
        }

        // Privatpersonen von Person und Vorgang
        $privat = iterator_to_array($repo('Betreuter')->getRelation($p, 'kontakte')->find());

        if ($vorgang) {
            $privat = [...$privat, ...iterator_to_array($repo('Case')->getRelation($vorgang, 'contacts')->find())];
        }

        foreach ($privat as $k) {
            if ($this->acl->checkEntityRead($k)) {
                $empfaenger[] = $eintrag($k, 'Kontakt');
            }
        }

        $empfaenger[] = ['id' => 'User:' . $this->user->getId(), 'name' => 'Ich (intern, z. B. Aktennotiz)'];

        $vorlagen = [];

        foreach ($this->entityManager->getRDBRepository(self::VORLAGE)->where(['aktiv' => true])->order('name')->find() as $v) {
            $vorlagen[] = ['id' => $v->getId(), 'name' => $v->get('name'), 'fragen' => $this->rueckfragen->fragen($v),
                'antworten' => (object) $this->rueckfragen->gemerkt($p, $v->getId())];
        }

        // ausfüllbare PDF-Formulare (Plan 2c.8) neben den Briefvorlagen
        foreach ($this->entityManager->getRDBRepository(Formulare::ENTITY)->where(['aktiv' => true])->order('name')->find() as $f) {
            $this->acl->checkEntityRead($f) && $vorlagen[] = ['id' => 'Formular:' . $f->getId(), 'name' => 'Formular: ' . $f->get('name'),
                'fragen' => [], 'antworten' => (object) []];
        }

        $eindeutig = [];

        foreach ($empfaenger as $e) {
            $eindeutig[$e['id']] ??= $e;
        }

        // Übriges Adressbuch, damit auch noch nicht verknüpfte Empfänger zu finden sind (der Brief verknüpft sie dann)
        foreach ($repo('Account')->order('name')->find() as $a) {
            if (!isset($eindeutig['Account:' . $a->getId()]) && $this->acl->checkEntityRead($a)) {
                $eindeutig['Account:' . $a->getId()] = ['id' => 'Account:' . $a->getId(), 'name' => 'Institution: ' . $a->get('name'),
                    'gruppe' => 'Adressbuch'];
            }
        }

        foreach ($repo('Contact')->order('lastName')->find() as $k) {
            if (!isset($eindeutig['Contact:' . $k->getId()]) && $this->acl->checkEntityRead($k)) {
                $eindeutig['Contact:' . $k->getId()] = ['id' => 'Contact:' . $k->getId(), 'name' => ($k->get('accountId')
                    ? 'Ansprechpartner: ' . $k->get('name') . ' (' . $k->get('accountName') . ')' : 'Kontakt: ' . $k->get('name')),
                    'gruppe' => 'Adressbuch'];
            }
        }

        return (object) [
            'absender' => [
                ['id' => 'User:' . $this->user->getId(), 'name' => 'Ich: ' . $this->user->get('name')],
                $eintrag($p, 'Betreute Person'),
            ],
            'empfaenger' => array_values($eindeutig),
            'vorlagen' => $vorlagen,
            'profile' => $this->absenderprofile->fuerBenutzer($this->user),
        ];
    }

    /**
     * Neuen Brief aus einer Vorlage erzeugen und als Dokument (Ausgang) der betreuten Person ablegen.
     *
     * @throws BadRequest
     * @throws Forbidden
     * @throws NotFound
     */
    public function briefErstellen(stdClass $data): Entity
    {
        if (!$this->acl->checkScope('Document', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden('Keine Berechtigung, Dokumente anzulegen.');
        }

        $p = $this->lesbar('Betreuter', (string) ($data->betreuterId ?? ''));
        $absender = $this->beteiligter((string) ($data->absender ?? ''), 'Absender');
        $empfaenger = $this->beteiligter((string) ($data->empfaenger ?? ''), 'Empfänger');
        $vorgang = !empty($data->vorgangId) ? $this->lesbar('Case', (string) $data->vorgangId) : null;
        $betreff = trim((string) ($data->betreff ?? ''));
        $leer = in_array((string) ($data->vorlageId ?? ''), ['', 'leer'], true);
        $formular = str_starts_with((string) ($data->vorlageId ?? ''), 'Formular:')
            ? $this->lesbar(Formulare::ENTITY, substr((string) $data->vorlageId, 9)) : null;

        if ($formular) {
            $docx = $this->formulare->erzeugen($formular, $this->platzhalter($data));
            $titel = $betreff !== '' ? $betreff : $formular->get('name');
        } elseif ($leer) {
            $docx = $this->leeresDocx();
            $titel = $betreff !== '' ? $betreff : 'Neues Dokument';
        } else {
            $vorlage = $this->lesbar(self::VORLAGE, (string) $data->vorlageId);
            $datei = $vorlage->get('dateiId') ? $this->entityManager->getEntityById('Attachment', $vorlage->get('dateiId')) : null;

            $endung = $datei ? strtolower(pathinfo((string) $datei->get('name'), PATHINFO_EXTENSION)) : '';

            if (!in_array($endung, DocxMerge::ENDUNGEN, true)) {
                throw new BadRequest('Die Briefvorlage braucht eine Word-Datei (.docx, .docm, .dotx oder .dotm).');
            }

            $profil = !empty($data->profilId) ? $this->lesbar(Absenderprofile::ENTITY, (string) $data->profilId) : null;
            $docx = $this->merge->merge(
                $this->absenderprofile->briefkopf($this->entityManager->getRDBRepository('Attachment')->getContents($datei), $profil),
                $this->rueckfragen->werte($vorlage, $p, isset($data->antworten) ? (object) $data->antworten : null) + $this->platzhalter($data)
            );
            $docx = $this->absenderprofile->logo($docx, $profil);
            $titel = $betreff !== '' ? $betreff : $vorlage->get('name');
        }

        // Richtung: an sich selbst = intern, von außen an mich = Eingang, sonst Ausgang
        $anMich = $empfaenger->getEntityType() === 'User';
        $richtung = $anMich ? ($absender->getEntityType() === 'User' ? 'Intern' : 'Eingang') : 'Ausgang';

        $name = mb_substr($titel . ($anMich ? '' : ' – ' . $empfaenger->get('name')) . ' – ' . date('d.m.Y'), 0, 200);

        $att = $this->entityManager->createEntity('Attachment', [
            'name' => preg_replace('/[\/\\\\:*?"<>|]+/', '-', $name) . ($formular ? '.pdf' : '.docx'),
            'type' => $formular ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'role' => 'Attachment',
            'relatedType' => 'Document',
            'field' => 'file',
            'contents' => $docx,
        ]);

        // Ansprechpartner einer Institution: Empfänger ist die Institution, der Kontakt wird „z. Hd.“
        $ansprechpartner = $empfaenger->getEntityType() === 'Contact' && $empfaenger->get('accountId') ? $empfaenger : null;
        $empfaengerDok = $ansprechpartner ? ($this->entityManager->getEntityById('Account', $ansprechpartner->get('accountId')) ?? $empfaenger) : $empfaenger;

        $doc = $this->entityManager->createEntity('Document', [
            'name' => $name,
            'fileId' => $att->getId(),
            'status' => 'Active',
            'betreuteIds' => [$p->getId()],
            'vorgangId' => $vorgang?->getId(),
            'richtung' => $richtung,
            'absenderType' => $absender->getEntityType(),
            'absenderId' => $absender->getId(),
            'empfaengerType' => $empfaengerDok->getEntityType(),
            'empfaengerId' => $empfaengerDok->getId(),
            'ansprechpartnerId' => $ansprechpartner?->getId(),
            'formularId' => $formular?->getId(),
            'dokumentDatum' => date('Y-m-d'),
            'assignedUserId' => $this->user->getId(),
            'teamsIds' => $p->getLinkMultipleIdList('teams'),
        ]);

        // aus einer Aufgabe heraus erstellt: das Dokument liegt auch in der Aufgabe
        $aufgabe = !empty($data->aufgabeId) ? $this->lesbar('Task', (string) $data->aufgabeId) : null;
        $aufgabe && $this->entityManager->getRDBRepository('Task')->getRelation($aufgabe, 'dokumente')->relate($doc);

        $att->set('relatedId', $doc->getId());
        $this->entityManager->saveEntity($att);

        return $doc;
    }

    /**
     * Leeres Word-Dokument (A4, Arial 11 pt, Ränder wie im Standardbrief).
     */
    private function leeresDocx(): string
    {
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $teile = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . "<Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"word/document.xml\"/></Relationships>",
            'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . "<Relationship Id=\"rId1\" Type=\"$rel/styles\" Target=\"styles.xml\"/></Relationships>",
            'word/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . "<w:styles $ns><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii=\"Arial\" w:hAnsi=\"Arial\" w:cs=\"Arial\"/>"
                . '<w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="de-DE"/></w:rPr></w:rPrDefault>'
                . '<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault>'
                . '</w:docDefaults></w:styles>',
            'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . "<w:document $ns><w:body><w:p/><w:sectPr><w:pgSz w:w=\"11906\" w:h=\"16838\"/>"
                . '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1418" w:header="709" w:footer="709" w:gutter="0"/>'
                . '</w:sectPr></w:body></w:document>',
        ];

        $datei = tempnam(sys_get_temp_dir(), 'bt-leer');
        $zip = new \ZipArchive();
        $zip->open($datei, \ZipArchive::OVERWRITE);

        foreach ($teile as $name => $inhalt) {
            $zip->addFromString($name, $inhalt);
        }

        $zip->close();
        $docx = (string) file_get_contents($datei);
        @unlink($datei);

        return $docx;
    }

    /**
     * „Typ:id“ → lesbarer Beteiligter (Institution, Kontakt, betreute Person, Benutzer).
     *
     * @throws BadRequest
     * @throws Forbidden
     * @throws NotFound
     */
    private function beteiligter(string $wert, string $rolle): Entity
    {
        [$typ, $id] = array_pad(explode(':', $wert, 2), 2, '');

        if (!in_array($typ, ['Account', 'Contact', 'Betreuter', 'User'], true) || $id === '') {
            throw new BadRequest("Bitte einen $rolle wählen.");
        }

        return $typ === 'User' && $id === $this->user->getId() ? $this->user : $this->lesbar($typ, $id);
    }

    /**
     * Alle Platzhalter eines Briefs bzw. Berichts ({{…}} in der Vorlage). Felder wie bei briefErstellen; optional
     * „stichtag“ (Y-m-d, Standard heute) für den Berichtszeitraum.
     *
     * @return array<string, string|list<array<string, string>>>
     * @throws BadRequest
     * @throws Forbidden
     * @throws NotFound
     */
    public function platzhalter(stdClass $data): array
    {
        $p = $this->lesbar('Betreuter', (string) ($data->betreuterId ?? ''));
        $vorgang = !empty($data->vorgangId) ? $this->lesbar('Case', (string) $data->vorgangId) : null;
        $stichtag = (string) ($data->stichtag ?? '') ?: date('Y-m-d');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $stichtag)) {
            throw new BadRequest('Stichtag im Format JJJJ-MM-TT.');
        }

        $absender = $this->beteiligter((string) ($data->absender ?? ''), 'Absender');
        $profil = !empty($data->profilId) ? $this->lesbar(Absenderprofile::ENTITY, (string) $data->profilId) : null;

        return $this->absenderprofile->werte($profil, $this->werte($p, $absender,
            $this->beteiligter((string) ($data->empfaenger ?? ''), 'Empfänger'), $vorgang, trim((string) ($data->betreff ?? ''))),
            $absender->getEntityType() === 'User')
            + ['brief.text' => trim((string) ($data->text ?? ''))]
            + $this->berichtsdaten->werte($p, $stichtag)
            + $this->stammblatt->platzhalter($p, $stichtag)
            + $this->beteiligte->platzhalter($p, $stichtag)
            + $this->angaben->platzhalter($p, $stichtag)
            + $this->erstgespraech->platzhalter($p)
            + $this->finanzblatt->platzhalter($p, $stichtag)
            + $this->rechnungslegung->platzhalter($p, $stichtag)
            // jedes weitere Feld der Person, ohne eigene Formatierung (die gebauten Platzhalter oben haben Vorrang)
            + $this->feldwerte->alle($p, 'betreuter.');
    }

    /**
     * @return array<string, string>
     */
    private function werte(Entity $p, Entity $absender, Entity $empfaenger, ?Entity $vorgang, string $betreff): array
    {
        $fmt = fn (?string $d) => $d ? date('d.m.Y', strtotime($d)) : '';
        $gericht = $p->get('betreuungsgerichtId') ? $this->entityManager->getEntityById('Account', $p->get('betreuungsgerichtId')) : null;

        if ($absender->getEntityType() === 'User') {
            // Betreuer/in: Briefkopf aus der Abrechnungsvorlage des Vorgangs „Rechtliche Betreuung“, sonst vom Benutzer.
            $rb = $this->entityManager->getRDBRepository('Case')
                ->where(['betreuterId' => $p->getId(), 'vorgangsart' => AbrechnungService::VORGANGSART])
                ->findOne();
            $av = $rb?->get('abrechnungsvorlageId')
                ? $this->entityManager->getEntityById(AbrechnungService::VORLAGE, $rb->get('abrechnungsvorlageId')) : null;
            $abs = fn (string $f, ?string $sonst = '') => (string) ($av?->get($f) ?: $sonst);
            $a = [
                'name' => $abs('absenderName', $absender->get('name')),
                'zusatz' => $abs('absenderZusatz'),
                'strasse' => $abs('absenderStrasse'),
                'plz' => $abs('absenderPlz'),
                'ort' => $abs('absenderOrt'),
                'telefon' => $abs('absenderTelefon', $absender->get('phoneNumber')),
                'email' => $abs('absenderEmail', $absender->get('emailAddress')),
            ];
        } else {
            $a = [
                'name' => (string) $absender->get('name'),
                'zusatz' => '',
                ...$this->anschrift->teile($absender),
                'telefon' => (string) $absender->get('phoneNumber'),
                'email' => (string) $absender->get('emailAddress'),
            ];
        }

        return [
            'datum' => date('d.m.Y'),
            'betreff' => $betreff,
            'absender.name' => $a['name'],
            'absender.zusatz' => $a['zusatz'],
            'absender.strasse' => $a['strasse'],
            'absender.plzOrt' => trim($a['plz'] . ' ' . $a['ort']),
            'absender.ort' => $a['ort'],
            'absender.telefon' => $a['telefon'],
            'absender.telefonZeile' => $a['telefon'] !== '' ? 'Tel. ' . $a['telefon'] : '',
            'absender.email' => $a['email'],
            'betreuter.name' => (string) $p->get('name'),
            'betreuter.vorname' => (string) $p->get('firstName'),
            'betreuter.nachname' => (string) $p->get('lastName'),
            'betreuter.geburtsdatum' => $fmt($p->get('geburtsdatum')),
            'betreuter.anschrift' => $this->anschrift->block($p),
            'betreuter.strasse' => (string) $p->get('addressStreet'),
            'betreuter.plzOrt' => trim($p->get('addressPostalCode') . ' ' . $p->get('addressCity')),
            'betreuter.aktenzeichen' => (string) $p->get('aktenzeichen'),
            'gericht.name' => (string) $gericht?->get('name'),
            'gericht.anschrift' => $gericht ? $this->anschrift->block($gericht) : '',
            'empfaenger.name' => (string) $empfaenger->get('name'),
            'empfaenger.anschrift' => $this->anschrift->block($empfaenger),
            'vorgang.name' => (string) $vorgang?->get('name'),
            'vorgang.vorgangsart' => (string) $vorgang?->get('vorgangsart'),
            'benutzer.name' => (string) $this->user->get('name'),
            'benutzer.email' => (string) $this->user->get('emailAddress'),
            'benutzer.telefon' => (string) $this->user->get('phoneNumber'),
        ];
    }

    /**
     * @throws Forbidden
     * @throws NotFound
     */
    private function lesbar(string $typ, string $id): Entity
    {
        $e = $id !== '' ? $this->entityManager->getEntityById($typ, $id) : null;

        if (!$e) {
            throw new NotFound();
        }

        if (!$this->acl->checkEntityRead($e)) {
            throw new Forbidden();
        }

        return $e;
    }
}
