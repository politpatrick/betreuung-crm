<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use Espo\Core\Container;
use Espo\Core\DataManager;
use Espo\Core\InjectableFactory;
use Espo\Core\Utils\Config;
use Espo\Core\Utils\Config\ConfigWriter;
use Espo\Core\Utils\Metadata;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Runs after installing (and after every upgrade) of the "Betreuung" extension.
 * Idempotent: creates only what is missing, never overwrites admin changes.
 */
class AfterInstall
{
    private const TEAM = 'Vertretungsgruppe A';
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

    public function run(Container $container, array $params = []): void
    {
        $config = $container->getByClass(Config::class);
        $entityManager = $container->getByClass(EntityManager::class);
        $configWriter = $container->getByClass(InjectableFactory::class)->create(ConfigWriter::class);

        $tabList = $config->get('tabList') ?? [];
        $isFirstInstall = !in_array('Betreuter', $tabList, true);

        if ($isFirstInstall) {
            // Navigation tailored to a guardianship office; leads, opportunities, campaigns hidden.
            $configWriter->set('tabList', [
                'BetreuungPosteingang', 'Betreuter', 'Case', 'Task', 'Calendar', 'Meeting', 'Call', 'Email',
                (object) ['type' => 'divider', 'text' => 'Adressbuch', 'id' => 'btAdr'],
                'Account', 'Contact', 'Document',
                (object) ['type' => 'divider', 'text' => 'Büro', 'id' => 'btBuero'],
                'User', 'Team',
            ]);

            if ($config->get('timeZone') === 'UTC') {
                $configWriter->set('timeZone', 'Europe/Berlin');
            }

            if ($config->get('weekStart') === 0) {
                $configWriter->set('weekStart', 1);
            }

            $configWriter->save();
        } elseif (!in_array('BetreuungPosteingang', $tabList, true)) {
            // Upgrade from 1.0.x: add the Posteingang tab right before Betreute Personen.
            $pos = array_search('Betreuter', $tabList, true);
            array_splice($tabList, $pos === false ? 0 : $pos, 0, ['BetreuungPosteingang']);
            $configWriter->set('tabList', $tabList);
            $configWriter->save();
        }

        // Vertrieb und Marketing gibt es nicht (Objekte abgeschaltet): aus Schnellerfassung, Suche und Menü nehmen
        $abgeschaltet = ['Opportunity', 'Lead', 'Campaign', 'TargetList', 'MassEmail'];

        foreach (['tabList', 'quickCreateList', 'globalSearchEntityList'] as $liste) {
            $werte = $config->get($liste) ?? [];
            $ohne = array_values(array_filter($werte, fn ($w) => !in_array($w, $abgeschaltet, true)));

            if ($ohne !== $werte) {
                $configWriter->set($liste, $ohne);
                $configWriter->save();
            }
        }

        // Name der Anwendung (Browser-Tab, Anmeldeseite), sofern noch der von EspoCRM
        if (in_array($config->get('applicationName'), [null, '', 'EspoCRM'], true)) {
            $configWriter->set('applicationName', 'Betreuung');
            $configWriter->save();
        }

        // Logo der Anmeldeseite (in der Leiste je Theme über metadata/themes); ein Firmenlogo hat Vorrang
        if (!$config->get('logoSrc')) {
            $configWriter->set('logoSrc', 'client/custom/modules/betreuung/img/logo.png');
            $configWriter->save();
        }

        // Standard-Dashboard für neue Benutzer (nur statt des unveränderten Dashboards von EspoCRM)
        $ids = array_column(json_decode(json_encode($config->get('dashboardLayout') ?? []), true)[0]['layout'] ?? [], 'id');

        if (!$ids || in_array('default-activities', $ids, true)) {
            [$layout, $optionen] = $this->dashboard();
            $configWriter->set('dashboardLayout', $layout);
            $configWriter->set('dashletsOptions', $optionen);
            $configWriter->save();
        }

        $tabList = $config->get('tabList') ?? [];

        if (!in_array('BetreuungAbrechnung', $tabList, true) && !in_array('BetreuungAbrechnungsvorlage', $tabList, true)) {
            // Upgrade auf 1.6: Abrechnungen nach den Vorgängen, Vorlagen ans Ende (Büro).
            $pos = array_search('Case', $tabList, true);
            array_splice($tabList, $pos === false ? count($tabList) : $pos + 1, 0, ['BetreuungAbrechnung']);
            $tabList[] = 'BetreuungAbrechnungsvorlage';
            $configWriter->set('tabList', $tabList);
            $configWriter->save();
        }

        foreach ($this->getRoles() as $name => $data) {
            $exists = $entityManager->getRDBRepository('Role')->where(['name' => $name])->findOne();

            if ($exists) {
                // Upgrade: add permissions for new scopes, never overwrite existing ones.
                $current = (array) ($exists->get('data') ?? []);
                $missing = array_diff_key($data, $current);

                if ($missing) {
                    $exists->set('data', (object) array_merge($current, $missing));
                    $entityManager->saveEntity($exists);
                }

                // Änderungsprotokoll (14c): Betreuer:innen sehen alte Werte – nur wenn noch nichts eingestellt ist
                if ($name === 'Betreuer/in' && $exists->get('auditPermission') === 'not-set') {
                    $exists->set('auditPermission', 'yes');
                    $entityManager->saveEntity($exists);
                }

                continue;
            }

            $entityManager->createEntity('Role', [
                'name' => $name,
                'data' => $data,
                'fieldData' => (object) [],
                'assignmentPermission' => 'team',
                'userPermission' => 'team',
                'exportPermission' => $name === 'Büro/Verwaltung' ? 'yes' : 'no',
                'massUpdatePermission' => $name === 'Nur lesen (Vertretung/Praktikum)' ? 'no' : 'yes',
                'portalPermission' => 'no',
                'groupEmailAccountPermission' => 'no',
                'dataPrivacyPermission' => 'no',
                'auditPermission' => $name === 'Betreuer/in' ? 'yes' : 'no',
            ]);
        }

        if (!$entityManager->getRDBRepository('Team')->where(['name' => self::TEAM])->findOne()) {
            $entityManager->createEntity('Team', ['name' => self::TEAM]);
        }

        // Sicherheitsnetz für den Fristen-Webhook (holt Fristen nach, wenn EspoCRM nicht erreichbar war);
        // täglich fällige Vergütungsanträge und abgelaufene Aufbewahrungsfristen.
        $jobs = [
            'BetreuungFristenNachholen' => ['Betreuung: Widerspruchsfristen nachholen', '*/15 * * * *'],
            'BetreuungVerguetungFristen' => ['Betreuung: Vergütungsanträge fällig', '30 6 * * *'],
            'BetreuungLoeschfristen' => ['Betreuung: Aufbewahrungsfristen', '45 6 * * *'],
            'BetreuungVertretungen' => ['Betreuung: Vertretungen beginnen und beenden', '5 0 * * *'],
            'BetreuungEmailArchiv' => ['Betreuung: E-Mails in paperless ablegen', '*/5 * * * *'],
        ];

        foreach ($jobs as $job => [$name, $scheduling]) {
            if (!$entityManager->getRDBRepository('ScheduledJob')->where(['job' => $job])->findOne()) {
                $entityManager->createEntity('ScheduledJob', [
                    'name' => $name,
                    'job' => $job,
                    'status' => 'Active',
                    'scheduling' => $scheduling,
                ]);
            }
        }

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
        $this->vorgangsvorlagenUmstellen($entityManager);
        $erstmals = !$entityManager->getRDBRepository('BetreuungAufgabenvorlage')->count();
        $erstmalsStandard = !$entityManager->getRDBRepository('BetreuungStandardvorgang')->count();
        $this->createStandardvorgaenge($entityManager, $container);
        $this->createAufgabenvorlagen($entityManager, $container);
        $this->vorgaengeZuordnen($entityManager);

        // Bestand mitziehen: Beteiligte der Zeilen-Rollen auch an den vorhandenen Stammblatt-Merkmalen (Formular = Zeile)
        $zeilen = $container->getByClass(InjectableFactory::class)->create(\Espo\Modules\Betreuung\Tools\Stammblatt\Zeilenbeteiligte::class);
        $personen = array_unique(array_map(fn ($m) => (string) $m->get('betreuterId'), iterator_to_array(
            $entityManager->getRDBRepository('BetreuungMerkmal')->select(['betreuterId'])->find())));

        foreach ($personen as $id) {
            $person = $entityManager->getEntityById('Betreuter', $id);
            $person && $zeilen->abgleichen($person);
        }

        $this->angabenUebernehmen($entityManager, $container);

        // Bestand mitziehen (ADR 0014): Freitext „Ziel/Maßnahme“ der Merkmale als Ziele übernehmen und das alte Feld leeren
        $spalten = array_column($entityManager->getPDO()->query('SHOW COLUMNS FROM betreuung_merkmal')->fetchAll(\PDO::FETCH_ASSOC), 'Field');

        if (in_array('ziel', $spalten, true)) {
            $ziele = $container->getByClass(InjectableFactory::class)->create(\Espo\Modules\Betreuung\Tools\Ziele\Ziele::class);
            $pdo = $entityManager->getPDO();

            foreach ($pdo->query("SELECT id, betreuter_id, bereich, merkmal, ziel FROM betreuung_merkmal WHERE deleted = 0 AND TRIM(COALESCE(ziel, '')) <> ''")
                ->fetchAll(\PDO::FETCH_ASSOC) as $z) {
                $ziele->uebernehmen((string) $z['betreuter_id'], (string) $z['bereich'], (string) $z['merkmal'], (string) $z['ziel']);
                $pdo->prepare('UPDATE betreuung_merkmal SET ziel = NULL WHERE id = ?')->execute([$z['id']]);
            }
        }

        // Bestand mitziehen: schon gesetzte „bis“-Felder der Themenkarten bekommen ihre Ablauf-Aufgabe (idempotent)
        $ablauf = $container->getByClass(InjectableFactory::class)->create(\Espo\Modules\Betreuung\Tools\Fristen\Ablauffristen::class);

        foreach (array_keys($ablauf->felder()) as $feld) {
            foreach ($entityManager->getRDBRepository('Betreuter')->where([$feld . '!=' => null])->find() as $person) {
                $ablauf->fuerFeld($person, $feld);
            }
        }

        // Bestand mitziehen: „Aufbewahrung bis“ für schon beendete Akten (Plan 14b; von Hand festgelegte bleiben)
        $aufbewahrung = $container->getByClass(InjectableFactory::class)->create(\Espo\Modules\Betreuung\Tools\Loeschung\Aufbewahrung::class);

        foreach ($entityManager->getRDBRepository('Betreuter')
            ->where(['status' => [...\Espo\Modules\Betreuung\Tools\Fristen\Betreuungsende::STATUS, 'Archiviert']])->find() as $person) {
            $aufbewahrung->aktualisieren($person);
        }

        // Menü: Aufgabenvorlagen einmalig (erste Installation) ans Ende; den Eintrag aus 1.15.0 (Vorgangsvorlage) entfernen
        $tabList = $config->get('tabList') ?? [];
        $neu = array_values(array_diff($tabList, ['BetreuungVorgangsvorlage']));
        $erstmals && !in_array('BetreuungAufgabenvorlage', $neu, true) && $neu[] = 'BetreuungAufgabenvorlage';
        $erstmalsStandard && !in_array('BetreuungStandardvorgang', $neu, true) && $neu[] = 'BetreuungStandardvorgang';

        // Einmalig: die Vorlagen-Einträge zu einem Menüpunkt „Vorlagen“ (Seite mit Reitern) zusammenfassen
        $menueNeu = !$config->get('betreuungVorlagenMenue');

        if ($menueNeu) {
            $vorlagen = ['BetreuungStandardvorgang', 'BetreuungAufgabenvorlage', 'BetreuungBriefvorlage', 'BetreuungAbrechnungsvorlage'];
            $stelle = min(array_keys(array_filter($neu, fn ($t) => in_array($t, $vorlagen, true))) ?: [count($neu)]);
            $neu = array_values(array_filter($neu, fn ($t) => !in_array($t, $vorlagen, true)));
            in_array('BetreuungVorlagen', $neu, true) || array_splice($neu, min($stelle, count($neu)), 0, ['BetreuungVorlagen']);
            $configWriter->set('betreuungVorlagenMenue', true);
        }

        // Einmalig: Menüpunkt „Registrierung“ (BtOG) nach „Vorlagen“
        $registrierungNeu = !$config->get('betreuungRegistrierungMenue');

        if ($registrierungNeu) {
            in_array('BetreuungRegistrierung', $neu, true) || array_splice($neu,
                ($i = array_search('BetreuungVorlagen', $neu, true)) === false ? count($neu) : $i + 1, 0, ['BetreuungRegistrierung']);
            $configWriter->set('betreuungRegistrierungMenue', true);
        }

        // Einmalig: Menüpunkt „Vertretungen“ nach „Registrierung“
        if (!$config->get('betreuungVertretungMenue')) {
            in_array('BetreuungVertretung', $neu, true) || array_splice($neu,
                ($i = array_search('BetreuungRegistrierung', $neu, true)) === false ? count($neu) : $i + 1, 0, ['BetreuungVertretung']);
            $configWriter->set('betreuungVertretungMenue', true);
        }

        // Einmalig: Menüpunkt „Auswertungen“ nach „Vertretungen“
        if (!$config->get('betreuungAuswertungMenue')) {
            in_array('BetreuungAuswertung', $neu, true) || array_splice($neu,
                ($i = array_search('BetreuungVertretung', $neu, true)) === false ? count($neu) : $i + 1, 0, ['BetreuungAuswertung']);
            $configWriter->set('betreuungAuswertungMenue', true);
        }

        // Einmalig: Menüpunkt „Unterwegs“ (Handy-Seite für Hausbesuche) nach „Betreute Personen“
        $unterwegsNeu = !$config->get('betreuungUnterwegsMenue');

        if ($unterwegsNeu) {
            in_array('BetreuungUnterwegs', $neu, true) || array_splice($neu,
                ($i = array_search('Betreuter', $neu, true)) === false ? 0 : $i + 1, 0, ['BetreuungUnterwegs']);
            $configWriter->set('betreuungUnterwegsMenue', true);
        }

        if ($neu !== $tabList || $menueNeu || $registrierungNeu || $unterwegsNeu) {
            $configWriter->set('tabList', $neu);
            $configWriter->save();
        }

        // Seit 1.9 legt PHP die Berichtsfristen an (Tools/Fristen/Berichtsfristen). Eine eigene Formel mit dem alten
        // Block würde Fristen doppelt anlegen – melden statt still ändern.
        foreach (['Betreuter', 'Task'] as $scope) {
            $eigene = 'custom/Espo/Custom/Resources/metadata/formula/' . $scope . '.json';

            if (is_file($eigene) && str_contains((string) file_get_contents($eigene), '[betreuung-setup]')) {
                $container->getByClass(\Espo\Core\Utils\Log::class)->warning("Betreuung: $eigene enthält noch die "
                    . 'Fristen-Formel der Erweiterung; Fristen entstehen jetzt in PHP. Block dort entfernen, sonst doppelte Aufgaben.');
            }
        }

        // Abrechnungsentwürfe neu berechnen (Anschriften wie im Brief, siehe Adressbuch/Anschrift)
        try {
            $container->getByClass(InjectableFactory::class)
                ->create(\Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService::class)
                ->aktualisiereEntwuerfe([]);
        } catch (\Throwable $e) {
            $container->getByClass(\Espo\Core\Utils\Log::class)
                ->warning('Betreuung: Abrechnungsentwürfe nicht neu berechnet: ' . $e->getMessage());
        }
        $this->ensureAuswahlwerte($container);

        // Beteiligte vorhandener Dokumente und Vorgänge an den betreuten Personen aufführen
        $container->getByClass(InjectableFactory::class)
            ->create(\Espo\Modules\Betreuung\Tools\Adressbuch\PersonVerknuepfung::class)
            ->alle();

        // Berichtsaufgaben und Vergütungsanträge an den Vorgang „Rechtliche Betreuung“
        $container->getByClass(InjectableFactory::class)
            ->create(\Espo\Modules\Betreuung\Tools\Fristen\VorgangZuordnung::class)
            ->alle();

        // „Betreute Person“ an allen Aufgaben (auch an Vorgängen) nachtragen
        $container->getByClass(InjectableFactory::class)
            ->create(\Espo\Modules\Betreuung\Tools\Fristen\AufgabePerson::class)
            ->alle();

        // ONLYOFFICE: Editor-Skript des Document Servers in der Content-Security-Policy erlauben
        $container->getByClass(InjectableFactory::class)
            ->create(\Espo\Modules\Betreuung\Tools\Onlyoffice\CspFreigabe::class)
            ->freigeben();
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
            'body' => file_get_contents(__DIR__ . '/verguetungsantrag.html'),
            'footer' => file_get_contents(__DIR__ . '/verguetungsantrag-fuss.html'),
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
     * Standardbrief (DIN 5008) als Word-Vorlage, nur wenn es noch keine Briefvorlage gibt.
     *
     * @return bool true, wenn angelegt
     */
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
        $frueher = json_decode((string) file_get_contents(__DIR__ . '/vorlagen-fruehere.json'), true) ?: [];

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
                'contents' => file_get_contents(__DIR__ . '/' . $datei),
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
     * Mitgelieferte Aufgabenvorlagen (metadata/app/betreuungAufgabenvorlagen) anlegen bzw. erneuern. Kennung + Prüfsumme:
     * vom Nutzer geänderte Vorlagen bleiben, gelöschte kommen nicht wieder.
     */
    private function createAufgabenvorlagen(EntityManager $entityManager, Container $container): void
    {
        $felder = ['name', 'vorgangsart', 'vorgangName', 'rolle', 'stammblattBereich', 'stammblattMerkmal', 'beschreibung', 'aufgaben', 'hinweise'];
        $summe = fn (array $w) => md5((string) json_encode(array_map(fn ($f) => (string) ($w[$f] ?? ''), $felder)));
        $repo = $entityManager->getRDBRepository('BetreuungAufgabenvorlage');
        $pdo = $entityManager->getPDO();

        foreach ((array) $container->get('metadata')->get(['app', 'betreuungAufgabenvorlagen', 'vorlagen']) as $def) {
            $neu = array_intersect_key($def, array_flip($felder));
            $vorhanden = $repo->where(['kennung' => $def['kennung']])->findOne();

            // Thema der Vorlage: Standardvorgang über seine Kennung (nur setzen, wenn noch keiner gewählt ist)
            $sv = !empty($def['standardvorgang'])
                ? $entityManager->getRDBRepository('BetreuungStandardvorgang')->where(['kennung' => $def['standardvorgang']])->findOne() : null;

            if ($vorhanden) {
                $jetzt = $summe(array_map(fn ($f) => $vorhanden->get($f), array_combine($felder, $felder)));

                if ($jetzt === $vorhanden->get('standardHash') && $jetzt !== $summe($neu)) {
                    $vorhanden->set($neu + ['standardHash' => $summe($neu)]);
                }

                $sv && !$vorhanden->get('standardvorgangId') && $vorhanden->set('standardvorgangId', $sv->getId());
                $vorhanden->isAttributeChanged('standardHash') || $vorhanden->isAttributeChanged('standardvorgangId')
                    ? $entityManager->saveEntity($vorhanden) : null;

                continue;
            }

            $neu['standardvorgangId'] = $sv?->getId();
            $geloescht = $pdo->prepare('SELECT COUNT(*) FROM betreuung_aufgabenvorlage WHERE kennung = ? AND deleted = 1');
            $geloescht->execute([$def['kennung']]);

            if (!$geloescht->fetchColumn()) {
                $entityManager->createEntity('BetreuungAufgabenvorlage', $neu + ['kennung' => $def['kennung'], 'aktiv' => true,
                    'standardHash' => $summe($neu)]);
            }
        }
    }

    /**
     * Mitgelieferte Standardvorgänge (metadata/app/betreuungStandardvorgaenge) anlegen bzw. erneuern – wie bei den
     * Aufgabenvorlagen: geänderte bleiben, gelöschte kommen nicht wieder.
     */
    private function createStandardvorgaenge(EntityManager $entityManager, Container $container): void
    {
        $felder = ['name', 'vorgangsart', 'aufgabenkreis', 'rollen', 'stammblattZeilen', 'signale', 'beschreibung', 'hinweise'];
        $summe = fn (array $w) => md5((string) json_encode(array_map(fn ($f) => (string) ($w[$f] ?? ''), $felder)));
        $repo = $entityManager->getRDBRepository('BetreuungStandardvorgang');
        $pdo = $entityManager->getPDO();

        foreach ((array) $container->get('metadata')->get(['app', 'betreuungStandardvorgaenge', 'vorgaenge']) as $def) {
            $neu = array_intersect_key($def, array_flip($felder));
            $vorhanden = $repo->where(['kennung' => $def['kennung']])->findOne();

            if ($vorhanden) {
                $jetzt = $summe(array_map(fn ($f) => $vorhanden->get($f), array_combine($felder, $felder)));

                if ($jetzt === $vorhanden->get('standardHash') && $jetzt !== $summe($neu)) {
                    $vorhanden->set($neu + ['standardHash' => $summe($neu)]);
                    $entityManager->saveEntity($vorhanden);
                }

                continue;
            }

            $geloescht = $pdo->prepare('SELECT COUNT(*) FROM betreuung_standardvorgang WHERE kennung = ? AND deleted = 1');
            $geloescht->execute([$def['kennung']]);

            if (!$geloescht->fetchColumn()) {
                $entityManager->createEntity('BetreuungStandardvorgang', $neu + ['kennung' => $def['kennung'], 'aktiv' => true,
                    'standardHash' => $summe($neu)]);
            }
        }
    }

    /**
     * Bestand mitziehen: vorhandene Vorgänge ohne Standardvorgang über ihren Namen zuordnen (gleicher Name, bekannte
     * Varianten, „Mietwohnung …“). Ändert nur das leere Feld „Standardvorgang“.
     */
    private function vorgaengeZuordnen(EntityManager $entityManager): void
    {
        $standard = [];

        foreach ($entityManager->getRDBRepository('BetreuungStandardvorgang')->where(['kennung!=' => null])->find() as $sv) {
            $standard[(string) $sv->get('kennung')] = $sv;
            $standard['name:' . mb_strtolower((string) $sv->get('name'))] = $sv;
        }

        $varianten = ['pflegeheim' => 'einrichtung', 'heim' => 'einrichtung', 'medizinische unterlagen' => 'medizin',
            'pflegeversicherung' => 'pflegekasse', 'jobcenter' => 'buergergeld', 'sozialhilfe' => 'grundsicherung', 'grundsicherung' => 'grundsicherung'];

        foreach ($entityManager->getRDBRepository('Case')->where(['standardvorgangId' => null, 'betreuterId!=' => null])->find() as $c) {
            $name = mb_strtolower(trim((string) $c->get('name')));
            $sv = $standard['name:' . $name] ?? (isset($varianten[$name]) ? ($standard[$varianten[$name]] ?? null) : null)
                ?? (str_starts_with($name, 'mietwohnung') ? ($standard['mietwohnung'] ?? null) : null);

            if ($sv) {
                $c->set('standardvorgangId', $sv->getId());
                $entityManager->saveEntity($c, ['skipHooks' => true, 'silent' => true]);
            }
        }
    }

    /**
     * 1.15.0 → 1.16: Vorgangsvorlagen werden Aufgabenvorlagen (ADR 0001). Eigene oder geänderte Vorlagen übernehmen,
     * dann die alte Tabelle und die Vorgangs-Felder aus 1.15.0 entfernen (Ergebnis gehört an die Aufgabe).
     */
    private function vorgangsvorlagenUmstellen(EntityManager $entityManager): void
    {
        $pdo = $entityManager->getPDO();

        if (!$pdo->query("SHOW TABLES LIKE 'betreuung_vorgangsvorlage'")->fetchColumn()) {
            return;
        }

        $felder = ['name', 'vorgangsart', 'rolle', 'stammblattBereich', 'stammblattMerkmal', 'beschreibung', 'aufgaben', 'hinweise'];
        $spalten = ['name', 'vorgangsart', 'rolle', 'stammblatt_bereich', 'stammblatt_merkmal', 'beschreibung', 'aufgaben', 'hinweise'];
        $summe = fn (array $w) => md5((string) json_encode(array_map(fn ($f) => (string) ($w[$f] ?? ''), $felder)));

        foreach ($pdo->query('SELECT kennung, standard_hash, aktiv, ' . implode(', ', $spalten)
            . ' FROM betreuung_vorgangsvorlage WHERE deleted = 0')->fetchAll(\PDO::FETCH_ASSOC) as $alt) {
            $werte = array_combine($felder, array_map(fn ($sp) => $alt[$sp], $spalten));

            // unveränderte mitgelieferte kommen ohnehin neu; eigene bzw. geänderte übernehmen
            if ($alt['kennung'] && $summe($werte) === $alt['standard_hash']) {
                continue;
            }

            $entityManager->createEntity('BetreuungAufgabenvorlage', $werte + ['aktiv' => (bool) $alt['aktiv']]);
        }

        $pdo->exec('DROP TABLE betreuung_vorgangsvorlage');

        foreach (['vorlage_id', 'stammblatt_bereich', 'stammblatt_merkmal', 'ergebnis', 'ergebnis_ab', 'ergebnis_uebernehmen',
            'ergebnis_uebernommen'] as $spalte) {
            $pdo->exec("ALTER TABLE `case` DROP COLUMN IF EXISTS `$spalte`");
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
            'contents' => file_get_contents(__DIR__ . '/' . $datei),
        ]);
        $vorlage->set('dateiId', $neu->getId());
        $entityManager->saveEntity($vorlage);
        $entityManager->removeEntity($alt);
    }

    private function createBriefvorlage(EntityManager $entityManager): bool
    {
        if ($entityManager->getRDBRepository('BetreuungBriefvorlage')->findOne()) {
            // Standardbrief neu (z. B. {{brief.text}} für Serienbriefe), solange unverändert
            $standard = $entityManager->getRDBRepository('BetreuungBriefvorlage')->where(['name' => 'Standardbrief (DIN 5008)'])->findOne();
            $standard && $this->vorlageErneuern($entityManager, $standard, 'briefvorlage-standard.docx',
                json_decode((string) file_get_contents(__DIR__ . '/vorlagen-fruehere.json'), true) ?: []);

            return false;
        }

        $datei = $entityManager->createEntity('Attachment', [
            'name' => 'Standardbrief.docx',
            'type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'role' => 'Attachment',
            'relatedType' => 'BetreuungBriefvorlage',
            'field' => 'datei',
            'contents' => file_get_contents(__DIR__ . '/briefvorlage-standard.docx'),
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

    /**
     * Hat jemand die Auswahllisten ergänzt (eigene Liste unter custom/), fehlen dort neue Werte der
     * Erweiterung. Diese werden ergänzt, Reihenfolge und eigene Werte bleiben.
     */
    private function ensureAuswahlwerte(Container $container): void
    {
        $metadata = $container->getByClass(Metadata::class);
        $changed = false;

        $em = $container->getByClass(EntityManager::class);
        $neu = [
            ['Case', 'vorgangsart', 'Rechtliche Betreuung'],
            ['Task', 'fristart', 'Vergütungsantrag'],
            ['Task', 'fristart', 'Zahlungseingang prüfen'],
            ['Task', 'fristart', 'Überprüfung Einwilligungsvorbehalt'],
            ['Task', 'fristart', 'Ende vorläufige Bestellung'],
            ['Task', 'fristart', 'Betreuungsende'],
            ['Task', 'fristart', 'Meldung an die Stammbehörde'],
        ];

        foreach (['Antrag', 'Widerspruch', 'Klage', 'Genehmigung beantragen', 'Schriftverkehr'] as $art) {
            $neu[] = ['Task', 'fristart', $art];
        }

        // Eigene Auswahllisten (custom) – einmal lesen, alle Änderungen darauf anwenden, einmal schreiben.
        // (getCustom() sieht set() erst nach save(); mehrere set() hintereinander überschrieben sich sonst.)
        $listen = [];
        $liste = function (string $scope, string $field) use (&$listen, $metadata): ?array {
            $key = "$scope.$field";

            if (!array_key_exists($key, $listen)) {
                $o = $metadata->getCustom('entityDefs', $scope)?->fields?->$field?->options ?? null;
                $listen[$key] = is_array($o) ? $o : null;
            }

            return $listen[$key];
        };
        $setze = function (string $scope, string $field, array $options) use (&$listen): void {
            $listen["$scope.$field"] = array_values($options);
        };

        // Aufgabenart „Genehmigung Betreuungsgericht“ heißt seit 1.9 „Genehmigung beantragen“ (Glossar: Genehmigung)
        if (($arten = $liste('Task', 'fristart')) !== null) {
            $setze('Task', 'fristart', array_unique(array_map(
                fn ($o) => $o === 'Genehmigung Betreuungsgericht' ? 'Genehmigung beantragen' : $o, $arten)));
        }

        $em->getPDO()->exec("UPDATE task SET fristart = 'Genehmigung beantragen' WHERE fristart = 'Genehmigung Betreuungsgericht'");

        foreach ($neu as [$scope, $field, $value]) {
            $options = $liste($scope, $field);

            if ($options === null || in_array($value, $options, true)) {
                continue;
            }

            $pos = array_search('Sonstiges', $options, true);
            array_splice($options, $field === 'vorgangsart' ? 1 : ($pos === false ? count($options) : $pos), 0, [$value]);
            $setze($scope, $field, $options);
        }

        // Vorgänge sind Themen (Aktenregister): Arbeitsschritte aus der eigenen Liste der Vorgangsarten,
        // sofern kein Vorgang sie nutzt – sie sind jetzt Aufgabenarten.
        if (($vorgangsarten = $liste('Case', 'vorgangsart')) !== null) {
            $setze('Case', 'vorgangsart', array_filter($vorgangsarten, fn ($o) =>
                !in_array($o, ['Antrag', 'Widerspruch', 'Klage', 'Genehmigung Betreuungsgericht', 'Genehmigung beantragen', 'Schriftverkehr'], true)
                || $em->getRDBRepository('Case')->where(['vorgangsart' => $o])->count() > 0));
        }

        foreach ($listen as $key => $options) {
            [$scope, $field] = explode('.', $key);
            $vorher = $metadata->getCustom('entityDefs', $scope)?->fields?->$field?->options ?? null;

            if ($options !== null && $options !== $vorher) {
                $metadata->set('entityDefs', $scope, ['fields' => [$field => ['options' => $options]]]);
                $changed = true;
            }
        }

        // Organisationseinheiten: Organisation im Namen („Einheit (Organisation)“)
        $organisation = $container->getByClass(InjectableFactory::class)
            ->create(\Espo\Modules\Betreuung\Tools\Adressbuch\Organisation::class);

        foreach ($em->getRDBRepository('Account')->where(['uebergeordnetId!=' => null])->find() as $einheit) {
            $org = $em->getEntityById('Account', $einheit->get('uebergeordnetId'));
            $soll = $org ? $organisation->einheitMitOrganisation((string) $einheit->get('name'), (string) $org->get('name')) : null;

            if ($soll && $soll !== $einheit->get('name')) {
                $einheit->set('name', $soll);
                $em->saveEntity($einheit);
            }
        }

        // Personen, die wie das Büro heißen: paperless erkennt sie nur über das Aktenzeichen
        try {
            $factory = $container->getByClass(InjectableFactory::class);
            $factory->create(\Espo\Modules\Betreuung\Tools\Paperless\TagSync::class)->fuerNamen(
                $factory->create(\Espo\Modules\Betreuung\Tools\Adressbuch\EigeneNamen::class)->namen()
            );
        } catch (\Throwable $e) {
            $container->getByClass(\Espo\Core\Utils\Log::class)
                ->warning('Betreuung: Personen-Tags nicht abgeglichen: ' . $e->getMessage());
        }

        // Halbjährliche Meldung an die Stammbehörde (BtOG) als Büro-Aufgabe – einmal anlegen, danach Folgefristen
        if (!$em->getRDBRepository('Task')->where(['fristart' => 'Meldung an die Stammbehörde'])->findOne()) {
            $admin = $em->getRDBRepository('User')->where(['type' => 'admin', 'isActive' => true])->findOne();
            $em->createEntity('Task', [
                'name' => 'Meldung an die Stammbehörde',
                'fristart' => 'Meldung an die Stammbehörde',
                'status' => 'Not Started',
                'dateEndDate' => date('n') < 7 ? date('Y') . '-07-01' : (date('Y') + 1) . '-01-01',
                'assignedUserId' => $admin?->getId(),
                'description' => 'Bestandsliste zum Stichtag erstellen (Betreute Personen → Bestandsliste) und mit den Angaben zum '
                    . 'Tätigkeitsumfang an die Stammbehörde (Betreuungsbehörde) senden. Termin nach Vorgabe der Behörde anpassen; '
                    . 'nach Erledigung entsteht die nächste Meldung ein halbes Jahr später.',
            ]);
        }

        // „Letzter persönlicher Kontakt“ aus vorhandenen Terminen und Anrufen
        $container->getByClass(InjectableFactory::class)
            ->create(\Espo\Modules\Betreuung\Tools\Kontakte\LetzterKontakt::class)
            ->alle();

        // Betreuungsgericht der Person = Institution des Vorgangs „Rechtliche Betreuung“
        $container->getByClass(InjectableFactory::class)
            ->create(\Espo\Modules\Betreuung\Tools\Adressbuch\Betreuungsgericht::class)
            ->alle();

        // Status der Person: „Beendet“ heißt seit 1.9 „Aufgehoben“ (Glossar: Betreuungsende)
        $em->getPDO()->exec("UPDATE betreuter SET status = 'Aufgehoben' WHERE status = 'Beendet'");

        // Status der Vorgänge: Offen / Ruhend / Abgeschlossen
        $em->getPDO()->exec("UPDATE `case` SET status = CASE
            WHEN status IN ('New', 'Assigned') THEN 'Offen'
            WHEN status = 'Pending' THEN 'Ruhend'
            WHEN status IN ('Closed', 'Rejected', 'Duplicate') THEN 'Abgeschlossen'
            ELSE status END
            WHERE status IN ('New', 'Assigned', 'Pending', 'Closed', 'Rejected', 'Duplicate')");

        if ($changed) {
            $metadata->save();
            $container->getByClass(InjectableFactory::class)->create(DataManager::class)->clearCache();
        }
    }

    /**
     * @return array<string, array<string, array<string, string>|bool>>
     */
    private function getRoles(): array
    {
        $full = fn (string $level, string $delete = 'own') =>
            ['create' => 'yes', 'read' => $level, 'edit' => $level, 'delete' => $delete, 'stream' => $level];
        $read = fn (string $level) =>
            ['create' => 'no', 'read' => $level, 'edit' => 'no', 'delete' => 'no', 'stream' => $level];
        $noStream = fn (array $a) => array_diff_key($a, ['stream' => true]);
        $shared = ['create' => 'yes', 'read' => 'all', 'edit' => 'all', 'delete' => 'no', 'stream' => 'all'];

        return [
            'Betreuer/in' => [
                'BetreuungZahlung' => $noStream($full('team')),
                'BetreuungVermoegen' => $noStream($full('team')),
                'BetreuungVermoegensstand' => $noStream($full('team')),
                'BetreuungBuchung' => $noStream($full('team')),
                'BetreuungMerkmal' => $noStream($full('team')),
                'BetreuungRegistrierung' => $noStream($full('own')),
                'BetreuungVertretung' => $noStream(['create' => 'yes', 'read' => 'all', 'edit' => 'own', 'delete' => 'own']),
                'BetreuungAngabe' => $noStream($full('team')),
                'BetreuungZiel' => $noStream($full('team')),
                'BetreuungAufgabenvorlage' => $noStream($read('all')),
                'BetreuungStandardvorgang' => $noStream($read('all')),
                'BetreuungGenehmigung' => $noStream($full('team')),
                'BetreuungPosteingang' => true,
                'BetreuungBriefvorlage' => $noStream($read('all')),
                'BetreuungAbsenderprofil' => $noStream($read('all')),
                'BetreuungFormular' => $noStream($read('all')),
                'BetreuungAbrechnung' => $noStream($full('team')),
                'BetreuungAbrechnungsvorlage' => $noStream($read('all')),
                'Betreuter' => $full('team', 'no'),
                'Case' => $full('team'),
                'Task' => $full('team'),
                'Meeting' => $full('team'),
                'Call' => $full('team'),
                'Document' => $noStream($full('team')),
                'Email' => ['create' => 'yes', 'read' => 'team', 'edit' => 'own', 'delete' => 'own'],
                'Account' => $shared,
                'Contact' => $shared,
            ],
            'Büro/Verwaltung' => [
                'BetreuungZahlung' => $noStream($full('all')),
                'BetreuungVermoegen' => $noStream($full('all')),
                'BetreuungVermoegensstand' => $noStream($full('all')),
                'BetreuungBuchung' => $noStream($full('all')),
                'BetreuungMerkmal' => $noStream($full('all')),
                'BetreuungRegistrierung' => $noStream($full('all')),
                'BetreuungVertretung' => $noStream($full('all', 'all')),
                'BetreuungAngabe' => $noStream($full('all')),
                'BetreuungZiel' => $noStream($full('all')),
                'BetreuungAufgabenvorlage' => $noStream($full('all', 'no')),
                'BetreuungStandardvorgang' => $noStream($full('all', 'no')),
                'BetreuungGenehmigung' => $noStream($full('all')),
                'BetreuungPosteingang' => true,
                'BetreuungBriefvorlage' => $noStream($full('all', 'no')),
                'BetreuungAbsenderprofil' => $noStream($full('all', 'no')),
                'BetreuungFormular' => $noStream($full('all', 'no')),
                'BetreuungAbrechnung' => $noStream($full('all')),
                'BetreuungAbrechnungsvorlage' => $noStream($full('all', 'no')),
                'Betreuter' => $full('all', 'no'),
                'Case' => $full('all', 'no'),
                'Task' => $full('all'),
                'Meeting' => $full('all'),
                'Call' => $full('all'),
                'Document' => $noStream($full('all')),
                'Email' => ['create' => 'yes', 'read' => 'team', 'edit' => 'own', 'delete' => 'own'],
                'Account' => $shared,
                'Contact' => $shared,
            ],
            'Nur lesen (Vertretung/Praktikum)' => [
                'BetreuungZahlung' => $noStream($read('team')),
                'BetreuungVermoegen' => $noStream($read('team')),
                'BetreuungVermoegensstand' => $noStream($read('team')),
                'BetreuungBuchung' => $noStream($read('team')),
                'BetreuungMerkmal' => $noStream($read('team')),
                'BetreuungRegistrierung' => $noStream($read('own')),
                'BetreuungVertretung' => $noStream($read('all')),
                'BetreuungAngabe' => $noStream($read('team')),
                'BetreuungZiel' => $noStream($read('team')),
                'BetreuungAufgabenvorlage' => $noStream($read('all')),
                'BetreuungStandardvorgang' => $noStream($read('all')),
                'BetreuungGenehmigung' => $noStream($read('team')),
                'BetreuungPosteingang' => false,
                'BetreuungBriefvorlage' => $noStream($read('all')),
                'BetreuungAbsenderprofil' => $noStream($read('all')),
                'BetreuungFormular' => $noStream($read('all')),
                'BetreuungAbrechnung' => $noStream($read('team')),
                'BetreuungAbrechnungsvorlage' => $noStream($read('all')),
                'Betreuter' => $read('team'),
                'Case' => $read('team'),
                'Task' => $read('team'),
                'Meeting' => $read('team'),
                'Call' => $read('team'),
                'Document' => $noStream($read('team')),
                'Email' => ['create' => 'no', 'read' => 'own', 'edit' => 'no', 'delete' => 'no'],
                'Account' => $read('all'),
                'Contact' => $read('all'),
            ],
        ];
    }

    /**
     * Zwei Spalten: links Aufgaben (nach Fälligkeit) und Kalender, rechts offene Vorgänge und E-Mails.
     *
     * @return array{0: array<int, mixed>, 1: array<string, mixed>}
     */
    private function dashboard(): array
    {
        $layout = [(object) ['name' => 'My Espo', 'layout' => [
            (object) ['id' => 'bt-aufgaben', 'name' => 'Tasks', 'x' => 0, 'y' => 0, 'width' => 2, 'height' => 4],
            (object) ['id' => 'bt-vorgaenge', 'name' => 'Cases', 'x' => 2, 'y' => 0, 'width' => 2, 'height' => 4],
            (object) ['id' => 'bt-kalender', 'name' => 'Calendar', 'x' => 0, 'y' => 4, 'width' => 2, 'height' => 4],
            (object) ['id' => 'bt-emails', 'name' => 'Emails', 'x' => 2, 'y' => 4, 'width' => 2, 'height' => 4],
        ]]];

        $zeilen = fn (array ...$r) => (object) ['rows' => array_map(fn ($z) => array_map(fn ($f) => (object) $f, $z), $r)];

        $optionen = (object) [
            'bt-aufgaben' => (object) [
                'title' => 'Meine Aufgaben', 'orderBy' => 'dateUpcoming', 'order' => 'asc', 'displayRecords' => 10,
                'expandedLayout' => $zeilen([['name' => 'name', 'link' => true]],
                    [['name' => 'dateEnd', 'soft' => true], ['name' => 'betreuter'], ['name' => 'parent']]),
                'searchData' => (object) ['bool' => (object) ['onlyMy' => true], 'primary' => 'actualStartingNotInFuture'],
            ],
            'bt-vorgaenge' => (object) [
                'title' => 'Meine Vorgänge', 'orderBy' => 'modifiedAt', 'order' => 'desc', 'displayRecords' => 10,
                'expandedLayout' => $zeilen([['name' => 'name', 'link' => true]],
                    [['name' => 'betreuter'], ['name' => 'vorgangsart'], ['name' => 'status']]),
                'searchData' => (object) ['bool' => (object) ['onlyMy' => true], 'primary' => 'open'],
            ],
            'bt-kalender' => (object) [
                'title' => 'Kalender', 'mode' => 'basicWeek', 'enabledScopeList' => ['Meeting', 'Call', 'Task'],
            ],
            'bt-emails' => (object) [
                'title' => 'E-Mails', 'orderBy' => 'dateSent', 'order' => 'desc', 'displayRecords' => 10,
            ],
        ];

        return [$layout, $optionen];
    }

    /**
     * Bestand mitziehen (ADR 0013): frühere Freitextfelder der Person (Diagnosen, Notfall-Diagnosen, Medikamente,
     * Allergien, Hilfsmittel) als Angaben übernehmen, eine je Zeile, und das alte Feld danach leeren – so kommen
     * gelöschte Angaben bei der nächsten Installation nicht wieder. Werte der Aufbewahrungsorte, die nicht in der neuen
     * Auswahlliste stehen, werden dort ergänzt.
     */
    private function angabenUebernehmen(EntityManager $entityManager, Container $container): void
    {
        $pdo = $entityManager->getPDO();
        $spalten = array_column($pdo->query('SHOW COLUMNS FROM betreuter')->fetchAll(\PDO::FETCH_ASSOC), 'Field');
        $angaben = $container->getByClass(InjectableFactory::class)->create(\Espo\Modules\Betreuung\Tools\Angaben\Angaben::class);
        // notfall_diagnosen nach diagnosen: gleiche Diagnosen werden dann nur als notfallrelevant markiert
        $alt = ['diagnosen' => ['diagnose', []], 'notfall_diagnosen' => ['diagnose', ['notfall' => true]],
            'medikamente' => ['medikament', []], 'allergien' => ['allergie', []], 'hilfsmittel' => ['hilfsmittel', []]];

        foreach ($alt as $spalte => [$art, $werte]) {
            if (!in_array($spalte, $spalten, true)) {
                continue;
            }

            foreach ($pdo->query("SELECT id, $spalte AS t FROM betreuter WHERE deleted = 0 AND $spalte IS NOT NULL AND TRIM($spalte) <> ''")
                ->fetchAll(\PDO::FETCH_ASSOC) as $z) {
                $angaben->uebernehmen($z['id'], $art, (string) $z['t'], $werte);
                $pdo->prepare("UPDATE betreuter SET $spalte = NULL WHERE id = ?")->execute([$z['id']]);
            }
        }

        $metadata = $container->get('metadata');
        $neu = false;

        foreach (['vorsorgevollmachtOrt' => 'vorsorgevollmacht_ort', 'patientenverfuegungOrt' => 'patientenverfuegung_ort',
            'testamentOrt' => 'testament_ort'] as $feld => $spalte) {
            $optionen = (array) $metadata->get(['entityDefs', 'Betreuter', 'fields', $feld, 'options']);
            $fehlend = array_diff(array_map('strval', $pdo->query("SELECT DISTINCT $spalte FROM betreuter WHERE deleted = 0 AND $spalte <> ''")
                ->fetchAll(\PDO::FETCH_COLUMN)), $optionen);

            if ($fehlend) {
                $metadata->set('entityDefs', 'Betreuter', ['fields' => [$feld => ['options' => [...$optionen, ...array_values($fehlend)]]]]);
                $neu = true;
            }
        }

        $neu && $metadata->save();
    }
}
