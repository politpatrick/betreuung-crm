<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\Utils\Config;
use Espo\Core\Utils\Config\ConfigWriter;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Mitgelieferte Vorlagen: Abrechnungsvorlagen (VBVG-Pauschalen, Ehrenamt), PDF-Vorlage des Vergütungsantrags,
 * Standardbrief und Berichtsvorlagen. Unverändert ausgelieferte Fassungen werden erneuert, bearbeitete bleiben.
 */
class Vorlagen implements Schritt
{
    private const PDF_VORLAGE = 'Vergütungsantrag (Betreuung)';
    private const PDF_VERSION = 'betreuung-vorlage:3';
    private const STEUERHINWEIS = 'Die Leistung ist nach § 4 Nr. 16 Satz 1 Buchst. k UStG von der Umsatzsteuer befreit.';

    /** Anlage zu § 8 Abs. 1 VBVG, Fassung ab 1.1.2026 (BGBl. 2025 I Nr. 109), Reihenfolge wie dort. */
    private const PAUSCHALEN = [
        '1' => [233, 115, 325, 192, 208, 98, 247, 144],
        '2' => [305, 155, 427, 250, 275, 130, 324, 190],
    ];
    private const PAUSCHALEN_FELDER = [
        'pNmStatErste12', 'pNmStatAb13', 'pNmAndErste12', 'pNmAndAb13',
        'pMlStatErste12', 'pMlStatAb13', 'pMlAndErste12', 'pMlAndAb13',
    ];

    private string $dateien = '';

    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
        private ConfigWriter $configWriter,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $this->dateien = $dateien;
        $entityManager = $this->entityManager;
        $config = $this->config;
        $configWriter = $this->configWriter;

        $this->createAbrechnungsvorlagen($entityManager);
        $this->createPdfVorlage($entityManager);

        if ($this->createBriefvorlage($entityManager)) {
            // Erstmals mit Briefvorlagen: Menüeintrag ans Ende (Büro).
            $tabList = $config->get('tabList') ?? [];

            if (!in_array('BetreuungBriefvorlage', $tabList, true)) {
                $tabList[] = 'BetreuungBriefvorlage';
                $configWriter->set('tabList', $tabList);
                $configWriter->save();
            }
        }

        $this->createBerichtsvorlagen($entityManager);
    }

    /**
     * Mitgelieferte Abrechnungsvorlagen, nur wenn es noch keine mit dem Namen gibt.
     */
    private function createAbrechnungsvorlagen(EntityManager $entityManager): void
    {
        $vorlagen = [];

        foreach (['Berufsbetreuer' => 'Berufsbetreuer/in', 'Betreuungsverein' => 'Betreuungsverein'] as $art => $label) {
            foreach (self::PAUSCHALEN as $stufe => $betraege) {
                $data = ['art' => $art, 'verguetungsstufe' => $stufe, 'gueltigAb' => '2026-01-01'];

                foreach (self::PAUSCHALEN_FELDER as $i => $feld) {
                    $data[$feld] = $betraege[$i];
                    $data[$feld . 'Currency'] = 'EUR';
                }

                $vorlagen["VBVG 2026 – $label, Stufe $stufe"] = $data;
            }
        }

        // § 1878 BGB: 18 × Höchstbetrag nach § 22 JVEG (25 €)
        $vorlagen['Ehrenamt – Aufwandspauschale § 1878 BGB'] = [
            'art' => 'Ehrenamt', 'gueltigAb' => '2023-01-01', 'aufwandspauschale' => 450, 'aufwandspauschaleCurrency' => 'EUR',
        ];

        foreach ($vorlagen as $name => $data) {
            if ($data['art'] !== 'Ehrenamt') {
                $data['steuerhinweis'] = self::STEUERHINWEIS;
            }

            $existing = $entityManager->getRDBRepository('BetreuungAbrechnungsvorlage')->where(['name' => $name])->findOne();

            if (!$existing) {
                $entityManager->createEntity('BetreuungAbrechnungsvorlage', ['name' => $name, 'aktiv' => true] + $data);
            } elseif (isset($data['steuerhinweis']) && !$existing->get('steuerhinweis') && !$existing->get('modifiedById')) {
                // Upgrade: unveränderte mitgelieferte Vorlage bekommt den Steuerhinweis.
                $existing->set('steuerhinweis', self::STEUERHINWEIS);
                $entityManager->saveEntity($existing, ['skipModifiedBy' => true]);
            }
        }
    }

    /**
     * Legt die PDF-Vorlage an bzw. ersetzt eine ältere, nie bearbeitete Fassung. Von Hand angepasste
     * Vorlagen bleiben unverändert.
     */
    private function createPdfVorlage(EntityManager $entityManager): void
    {
        $data = [
            'entityType' => 'BetreuungAbrechnung',
            'status' => 'Active',
            'filename' => 'Verguetung {{rechnungsnummer}} {{betreuter.lastName}}',
            'body' => file_get_contents($this->dateien . '/verguetungsantrag.html'),
            'footer' => file_get_contents($this->dateien . '/verguetungsantrag-fuss.html'),
            'printFooter' => true,
            'footerPosition' => 12,
            'leftMargin' => 20, 'rightMargin' => 15, 'topMargin' => 15, 'bottomMargin' => 28,
        ];

        $existing = $entityManager->getRDBRepository('Template')->where(['name' => self::PDF_VORLAGE])->findOne();

        if (!$existing) {
            $entityManager->createEntity('Template', ['name' => self::PDF_VORLAGE] + $data);

            return;
        }

        if (!str_contains((string) $existing->get('body'), self::PDF_VERSION) && !$existing->get('modifiedById')) {
            $existing->set($data);
            $entityManager->saveEntity($existing, ['skipModifiedBy' => true]);
        }
    }

    /**
     * Berichte nach § 1863 BGB als Briefvorlagen; je Bericht nur, wenn es noch keine Vorlage dieses Namens gibt
     * (von Hand geänderte oder gelöschte Vorlagen bleiben, wie sie sind – gelöschte kommen bei der nächsten Installation wieder).
     */
    private function createBerichtsvorlagen(EntityManager $entityManager): void
    {
        $berichte = [
            'bericht-anfang.docx' => ['Anfangsbericht (§ 1863 Abs. 1 BGB)', 'Mit Übernahme der Betreuung, innerhalb von drei Monaten nach Bestellung; Vermögensverzeichnis beifügen.'],
            'bericht-jahr.docx' => ['Jahresbericht (§ 1863 Abs. 3 BGB)', 'Mindestens einmal jährlich; mit der betreuten Person besprechen.'],
            'bericht-schluss.docx' => ['Schlussbericht (§ 1863 Abs. 4 BGB)', 'Bei Betreuerwechsel bzw. Ende der Betreuung; mit Angaben zur Herausgabe (§ 1872 BGB).'],
            'bericht-zahlungen.docx' => ['Übersicht laufende Zahlungen', 'Alle zum Stichtag laufenden Einnahmen und Ausgaben mit Summen – als Anlage zu Bericht oder Antrag.'],
            'bericht-stammblatt.docx' => ['Stammblatt', 'Basisdaten, Betreuungsverfahren und die Stammblatt-Merkmale aller Bereiche (Ist-Stand, Ressourcen, Wunsch, Ziel, Quelle/Status) – aus der Akte gefüllt.'],
            'bericht-notfall.docx' => ['Notfallübersicht', 'Eine Seite zum getrennten Aufbewahren: Notfallkontakte, Hausarzt, Krankenkasse, Diagnosen, Medikamente, Allergien, Vorsorge, Schlüssel – aus der Akte.'],
            'bericht-erstgespraech.docx' => ['Erstgespräch', 'Formular Erstgespräch (Teil A: Eckdaten, Ankommen, Sicht der Person, Akutcheck, Absprachen) und Teil C (informierte Stellen, Genehmigungen, Fristen) – aus der Akte und dem Termin „Erstgespräch“.'],
            'bericht-rechnung.docx' => ['Rechnungslegung (§ 1865 BGB)', 'Aus dem Haushaltsbuch: Konten und Barkasse mit Anfangs- und Endbestand, Einnahmen und Ausgaben nach Kategorien, Einzelaufstellung – Zeitraum ein Jahr bis zum Stichtag; Stichtag = letzter Tag des Rechnungsjahres.'],
            'bericht-vermoegen.docx' => ['Vermögensverzeichnis (§ 1835 BGB)', 'Vermögen, Verbindlichkeiten und regelmäßige Zahlungen zum Stichtag (Tag der Bestellung) mit Versicherung – Anlage zum Anfangsbericht.'],
        ];

        // Unverändert ausgelieferte Fassungen (MD5, alle früheren aus der Git-Historie – tools/vorlagen-pruefsummen.py,
        // läuft in build.sh) werden durch die neue ersetzt; selbst bearbeitete bleiben.
        $frueher = json_decode((string) file_get_contents($this->dateien . '/vorlagen-fruehere.json'), true) ?: [];

        foreach ($berichte as $datei => [$name, $hinweis]) {
            $vorhanden = $entityManager->getRDBRepository('BetreuungBriefvorlage')->where(['name' => $name])->findOne();

            if ($vorhanden) {
                $this->vorlageErneuern($entityManager, $vorhanden, $datei, $frueher);

                continue;
            }

            $anhang = $entityManager->createEntity('Attachment', [
                'name' => $name . '.docx',
                'type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'role' => 'Attachment',
                'relatedType' => 'BetreuungBriefvorlage',
                'field' => 'datei',
                'contents' => file_get_contents($this->dateien . '/' . $datei),
            ]);

            $vorlage = $entityManager->createEntity('BetreuungBriefvorlage', [
                'name' => $name,
                'dateiId' => $anhang->getId(),
                'aktiv' => true,
                'description' => $hinweis . ' Ausfüllhinweise stehen als Kommentare an den Überschriften und werden nicht gedruckt; '
                    . 'die Tabelle der monatlichen Einnahmen und Ausgaben rechnet selbst (nach dem Eintragen Felder aktualisieren).',
            ]);

            $anhang->set('relatedId', $vorlage->getId());
            $entityManager->saveEntity($anhang);
        }
    }

    /**
     * Unverändert ausgelieferte Fassung einer Vorlage durch die neue ersetzen; selbst bearbeitete bleiben.
     *
     * @param array<string, list<string>> $frueher MD5 früherer Fassungen je Datei (vorlagen-fruehere.json)
     */
    private function vorlageErneuern(EntityManager $entityManager, Entity $vorlage, string $datei, array $frueher): void
    {
        $alt = $vorlage->get('dateiId') ? $entityManager->getEntityById('Attachment', $vorlage->get('dateiId')) : null;
        $inhalt = $alt ? $entityManager->getRDBRepository('Attachment')->getContents($alt) : '';

        if (!$alt || !in_array(md5($inhalt), $frueher[$datei] ?? [], true)) {
            return;
        }

        $neu = $entityManager->createEntity('Attachment', [
            'name' => $alt->get('name'),
            'type' => $alt->get('type'),
            'role' => 'Attachment',
            'relatedType' => 'BetreuungBriefvorlage',
            'relatedId' => $vorlage->getId(),
            'field' => 'datei',
            'contents' => file_get_contents($this->dateien . '/' . $datei),
        ]);
        $vorlage->set('dateiId', $neu->getId());
        $entityManager->saveEntity($vorlage);
        $entityManager->removeEntity($alt);
    }

    /**
     * Standardbrief (DIN 5008) als Word-Vorlage, wenn es noch keine Briefvorlage gibt; sonst den Standardbrief erneuern.
     *
     * @return bool true, wenn angelegt
     */
    private function createBriefvorlage(EntityManager $entityManager): bool
    {
        if ($entityManager->getRDBRepository('BetreuungBriefvorlage')->findOne()) {
            // Standardbrief neu (z. B. {{brief.text}} für Serienbriefe), solange unverändert
            $standard = $entityManager->getRDBRepository('BetreuungBriefvorlage')->where(['name' => 'Standardbrief (DIN 5008)'])->findOne();
            $standard && $this->vorlageErneuern($entityManager, $standard, 'briefvorlage-standard.docx',
                json_decode((string) file_get_contents($this->dateien . '/vorlagen-fruehere.json'), true) ?: []);

            return false;
        }

        $datei = $entityManager->createEntity('Attachment', [
            'name' => 'Standardbrief.docx',
            'type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'role' => 'Attachment',
            'relatedType' => 'BetreuungBriefvorlage',
            'field' => 'datei',
            'contents' => file_get_contents($this->dateien . '/briefvorlage-standard.docx'),
        ]);

        $vorlage = $entityManager->createEntity('BetreuungBriefvorlage', [
            'name' => 'Standardbrief (DIN 5008)',
            'dateiId' => $datei->getId(),
            'aktiv' => true,
            'description' => 'Briefkopf und Absender kommen aus der Abrechnungsvorlage des Vorgangs „Rechtliche Betreuung“. '
                . 'Eigene Vorlagen: Word-Datei mit Platzhaltern wie {{empfaenger.anschrift}} hochladen.',
        ]);

        $datei->set('relatedId', $vorlage->getId());
        $entityManager->saveEntity($datei);

        return true;
    }
}
