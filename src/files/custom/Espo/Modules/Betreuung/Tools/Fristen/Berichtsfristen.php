<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Fristen;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Utils\Config;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Berichtspflichten als Aufgaben (§§ 1835, 1863, 1865 BGB): Erstfristen ab „Bestellt am“, die Überprüfung vor
 * „Überprüfung spätestens bis“ und Folgefristen nach Erledigung. Jede Frist entsteht höchstens einmal; Vorgang und
 * Person setzen danach die Task-Hooks (VorgangZuordnen, PersonSetzen). Maßgeblich bleibt, was das Gericht festlegt.
 */
class Berichtsfristen
{
    /** Aufgabenart => Monate nach Bestellung */
    public const ERSTFRISTEN = ['Vermögensverzeichnis' => 1, 'Anfangsbericht' => 3, 'Jahresbericht' => 12, 'Rechnungslegung' => 12];
    /** Vermögenssicherung als Erstfristen (Aufgabenkreis => [Titel => Tage nach Bestellung]) */
    public const VERMOEGENSSICHERUNG = [
        'Vermögenssorge' => ['Banken informieren, Konten sichern' => 7, 'Versicherungen und Verträge sichten' => 14,
            // Stammblatt B7c „Sicherung des Vermögens“
            'Saldenbestätigungen zum Bestellungsstichtag anfordern' => 14, 'Vollmachten und Verfügungsberechtigte prüfen' => 14,
            'Daueraufträge und Lastschriften prüfen' => 21, 'Sperrvereinbarung für Anlagekonten prüfen (§ 1845 BGB)' => 28,
            'Auffällige größere Überweisungen vor der Bestellung prüfen' => 28],
        'Entgegennahme/Öffnen der Post' => ['Post umleiten (Nachsendeauftrag)' => 7],
    ];
    public const UEBERPRUEFUNG = 'Überprüfung/Verlängerung';
    /** Monate vor „Überprüfung spätestens bis“ */
    public const UEBERPRUEFUNG_VORLAUF = 3;
    /** Stichtage an der Person: Feld => [Aufgabenart, Titel, Monate Vorlauf] – je eine offene Aufgabe */
    public const STICHTAGE = [
        'ueberpruefungBis' => [self::UEBERPRUEFUNG, 'Überprüfung/Verlängerung vorbereiten', self::UEBERPRUEFUNG_VORLAUF],
        'einwilligungsvorbehaltBis' => ['Überprüfung Einwilligungsvorbehalt', 'Überprüfung des Einwilligungsvorbehalts vorbereiten', 3],
        'vorlaeufigBis' => ['Ende vorläufige Bestellung', 'Vorläufige Bestellung endet – Verlängerung/endgültige Bestellung klären', 1],
    ];
    /** Aufgabenarten, die nach Erledigung wiederkehren => Monate (Meldung an die Stammbehörde: Büro-Aufgabe ohne Person) */
    public const FOLGEFRISTEN = ['Jahresbericht' => 12, 'Rechnungslegung' => 12, self::STAMMBEHOERDE => 6];
    public const STAMMBEHOERDE = 'Meldung an die Stammbehörde';
    private const ERLEDIGT = ['Completed', 'Canceled'];

    public function __construct(
        private EntityManager $entityManager,
        private FristRechner $rechner,
        private Config $config,
    ) {}

    /**
     * Erstfristen anlegen, sofern Bestellungsdatum gesetzt und noch nicht geschehen.
     *
     * @return int Anzahl angelegter Aufgaben
     */
    public function fuerBestellung(Entity $person): int
    {
        $bestellt = $person->get('bestellungsdatum');

        if (!$bestellt || $person->get('fristenAngelegt')) {
            return 0;
        }

        // Merker zuerst und atomar setzen (ohne Hooks): überlappende Speichervorgänge legen nicht doppelt an
        $gesetzt = $this->entityManager->getQueryExecutor()->execute(
            $this->entityManager->getQueryBuilder()->update()->in('Betreuter')
                ->set(['fristenAngelegt' => true])->where(['id' => $person->getId(), 'fristenAngelegt' => false])->build()
        )->rowCount();
        $person->set('fristenAngelegt', true);

        if ($gesetzt !== 1) {
            return 0;
        }

        foreach (self::ERSTFRISTEN as $art => $monate) {
            $this->anlegen($person, $art, $art, $this->rechner->plusMonate($bestellt, $monate));
        }

        $n = count(self::ERSTFRISTEN);

        // Vermögenssicherung nur, wenn die Vermögenssorge angeordnet ist (Post nur zusammen mit ihr)
        if (in_array('Vermögenssorge', (array) $person->get('aufgabenkreise'), true)) {
            foreach (array_intersect_key(self::VERMOEGENSSICHERUNG, array_flip((array) $person->get('aufgabenkreise'))) as $titel) {
                foreach ($titel as $name => $tage) {
                    $this->anlegen($person, 'Vermögenssicherung', $name, date('Y-m-d', strtotime($bestellt . " +$tage days")));
                    $n++;
                }
            }
        }

        return $n;
    }

    /**
     * Eine offene Aufgabe vor einem Stichtag der Person (siehe STICHTAGE): vorhandene verschieben, sonst anlegen.
     */
    public function fuerStichtag(Entity $person, string $feld): void
    {
        $bis = $person->get($feld);

        if (!$bis || !isset(self::STICHTAGE[$feld])) {
            return;
        }

        [$art, $titel, $monate] = self::STICHTAGE[$feld];
        $faellig = $this->rechner->plusMonate($bis, -$monate);
        $offen = $this->entityManager->getRDBRepository('Task')
            ->where(['betreuterId' => $person->getId(), 'fristart' => $art, 'status!=' => self::ERLEDIGT])
            ->findOne();

        if ($offen) {
            if ($offen->get('dateEndDate') !== $faellig) {
                $offen->set('dateEndDate', $faellig);
                $this->entityManager->saveEntity($offen);
            }

            return;
        }

        $this->anlegen($person, $art, $titel, $faellig);
    }

    /**
     * Nach Erledigung eines Jahresberichts, einer Rechnungslegung oder der Meldung an die Stammbehörde die nächste Frist – einmal je Zeitraum,
     * am selben Bezug (Person oder Vorgang „Rechtliche Betreuung“).
     */
    public function folgefrist(Entity $aufgabe): ?Entity
    {
        $datum = $this->faelligkeit($aufgabe);

        if (!isset(self::FOLGEFRISTEN[$aufgabe->get('fristart')]) || !$datum) {
            return null;
        }

        $person = $aufgabe->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $aufgabe->get('betreuterId')) : null;

        if ($person && Betreuungsende::beendet($person->get('status'))) {
            return null;
        }

        $faellig = $this->rechner->plusMonate($datum, self::FOLGEFRISTEN[$aufgabe->get('fristart')]);
        $schonDa = $this->entityManager->getRDBRepository('Task')
            ->where([
                'fristart' => $aufgabe->get('fristart'),
                'dateEndDate' => $faellig,
                'betreuterId' => $aufgabe->get('betreuterId'),
                // Büro-Aufgaben ohne Person (Meldung an die Stammbehörde) je zuständige Person
                ...($aufgabe->get('betreuterId') ? [] : ['assignedUserId' => $aufgabe->get('assignedUserId')]),
                'id!=' => $aufgabe->getId(),
            ])
            ->findOne();

        if ($schonDa) {
            return null;
        }

        return $this->entityManager->createEntity('Task', [
            'name' => $aufgabe->get('name'),
            'fristart' => $aufgabe->get('fristart'),
            'status' => 'Not Started',
            'dateEndDate' => $faellig,
            'parentType' => $aufgabe->get('parentType'),
            'parentId' => $aufgabe->get('parentId'),
            'assignedUserId' => $aufgabe->get('assignedUserId'),
            'teamsIds' => $aufgabe->getLinkMultipleIdList('teams'),
            'description' => $aufgabe->get('description'),
        ]);
    }

    /**
     * Fälligkeit als Datum; bei Aufgaben mit Uhrzeit (nur dateEnd, in UTC) der Tag in der Zeitzone des Büros.
     */
    private function faelligkeit(Entity $aufgabe): ?string
    {
        if ($aufgabe->get('dateEndDate')) {
            return $aufgabe->get('dateEndDate');
        }

        $mitZeit = $aufgabe->get('dateEnd');

        return $mitZeit ? (new DateTimeImmutable($mitZeit, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($this->config->get('timeZone') ?: 'UTC'))->format('Y-m-d') : null;
    }

    private function anlegen(Entity $person, string $art, string $titel, string $faellig): Entity
    {
        return $this->entityManager->createEntity('Task', [
            'name' => $titel . ' – ' . $person->get('name'),
            'fristart' => $art,
            'status' => 'Not Started',
            'dateEndDate' => $faellig,
            'parentType' => 'Betreuter',
            'parentId' => $person->getId(),
            'assignedUserId' => $person->get('assignedUserId'),
            'teamsIds' => $person->getLinkMultipleIdList('teams'),
        ]);
    }
}
