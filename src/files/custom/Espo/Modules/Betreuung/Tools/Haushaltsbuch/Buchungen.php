<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Haushaltsbuch;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Modules\Betreuung\Tools\Finanzen\Iban;
use Espo\Modules\Betreuung\Tools\Finanzen\IbanZuordnung;
use Espo\Modules\Betreuung\Tools\Protokoll\Verlauf;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use InvalidArgumentException;
use stdClass;

/**
 * Kontobewegungen (Plan 2c.14): Import aus Kontoauszugsdateien an einem Vermögensposten (Doppelte über Bankreferenz bzw.
 * Prüfsumme), Kategorie vorschlagen, Buchungen im Kassenbuch und Bestand eines Postens zu einem Tag.
 */
class Buchungen
{
    public const UMBUCHUNG = 'Umbuchung (eigene Konten, Barkasse)';

    /** Stichwörter in Gegenseite und Zweck → Kategorie, je für Eingänge (+1) oder Ausgänge (-1). */
    private const STICHWOERTER = [
        [1, '/rente|rentenversicherung|grundsicherung|wohngeld|b(ü|ue)rgergeld|jobcenter|lohn|gehalt|pflegegeld|kindergeld|sozialamt|amt f(ü|ue)r soziales/u', 'Lohn, Rente, Sozialleistungen'],
        [-1, '/verg(ü|ue)tung.*betreu|betreuerverg|vbvg/u', 'Betreuervergütung'],
        [-1, '/miete|heimkosten|pflegeheim|seniorenheim|wohnbau|wohnungsbau|hausverwaltung|nebenkosten|heimentgelt/u', 'Miete oder Heimkosten'],
        [-1, '/stadtwerke|strom|gasversorg|energie|e\.on|vattenfall|wasserversorg/u', 'Energie'],
        [-1, '/telekom|vodafone|telefonica|o2 |1&1|rundfunk|beitragsservice|internet|mobilfunk/u', 'Telefon, Internet, Rundfunkbeitrag'],
        [-1, '/versicherung|allianz|huk|ergo|debeka|axa|haftpflicht|hausrat|sterbegeld/u', 'Versicherungen'],
        [-1, '/mitglied|beitrag|abonnement|zeitung|verein|netflix|spotify/u', 'Mitgliedschaften, Abonnements'],
        [-1, '/taschengeld|barbetrag/u', 'Persönlicher Bedarf, Taschengeld'],
    ];
    private const BARGELD = '/bargeldauszahlung|geldautomat|auszahlung ga|^ga |\bga \d/u';

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private Kontoauszug $kontoauszug,
        private Verlauf $verlauf,
        private IbanZuordnung $ibanZuordnung,
    ) {}

    /** Vor dem Speichern: Name aus Gegenseite bzw. Zweck; Person und Zuständigkeit vom Konto bzw. der Kasse. */
    public function vorbereiten(Entity $b): void
    {
        $po = $b->get('postenId') ? $this->entityManager->getEntityById('BetreuungVermoegen', $b->get('postenId')) : null;
        $zweck = trim(preg_replace('/\s+/u', ' ', (string) $b->get('verwendungszweck')) ?? '');
        $b->set('name', mb_substr(trim((string) $b->get('gegenseite')) ?: ($zweck !== '' ? $zweck : 'Buchung'), 0, 200));
        $b->set('betrag', round((float) $b->get('betrag'), 2));
        $b->get('kategorie') === null && $b->set('kategorie', '');

        if ($po) {
            $b->set('betreuterId', $po->get('betreuterId'));

            if ($b->isNew()) {
                $b->get('assignedUserId') || $b->set('assignedUserId', $po->get('assignedUserId'));
                $b->getLinkMultipleIdList('teams') || $b->set('teamsIds', $po->getLinkMultipleIdList('teams'));
            }
        }
    }

    /**
     * Kontoauszug an einem Posten einlesen. Unbekannte CSV ohne gemerkte Zuordnung: braucheZuordnung mit Spalten und
     * Beispielzeilen; eine übergebene Zuordnung wird am Posten gemerkt.
     *
     * @param array<string, string> $zuordnung
     * @return array<string, mixed>
     */
    public function import(string $postenId, string $inhalt, array $zuordnung = []): array
    {
        $po = $this->posten($postenId);
        $zuordnung = array_filter(array_intersect_key($zuordnung, array_flip(Kontoauszug::FELDER)), fn ($v) => is_string($v) && $v !== '');
        $gemerkt = (array) ($po->get('importZuordnung') ?? []);

        try {
            $a = $this->kontoauszug->lesen($inhalt, $zuordnung ?: $gemerkt);
        } catch (InvalidArgumentException $e) {
            throw new BadRequest($e->getMessage());
        }

        if ($a['format'] === 'csv' && !$a['zeilen'] && $a['spalten'] && !($zuordnung ?: $gemerkt)) {
            return ['braucheZuordnung' => true, 'spalten' => $a['spalten'], 'beispiel' => $a['beispiel']];
        }

        $kontoIban = Iban::kompakt((string) ($po->get('iban') ?: $po->get('nummer')));

        if ($a['iban'] !== '' && $kontoIban !== '' && $kontoIban !== Iban::kompakt($a['iban'])) {
            throw new BadRequest("Die Datei gehört zum Konto {$a['iban']}, nicht zu „{$po->get('name')}“ ({$po->get('nummer')}).");
        }

        if ($a['format'] === 'csv' && $zuordnung) {
            $po->set('importZuordnung', (object) $zuordnung);
        }

        if ($a['iban'] !== '' && trim((string) $po->get('nummer')) === '') {
            $po->set('nummer', $a['iban']);
        }

        if ($a['iban'] !== '' && !$po->get('iban') && Iban::gueltig($a['iban'])) {
            $po->set('iban', Iban::kompakt($a['iban']));
        }

        $po->isAttributeChanged('importZuordnung') || $po->isAttributeChanged('nummer') || $po->isAttributeChanged('iban')
            ? $this->entityManager->saveEntity($po) : null;

        // Schlüssel: Bankreferenz, sonst Prüfsumme (mit laufender Nummer für gleiche Buchungen in einer Datei)
        $gesehen = [];
        $zeilen = [];

        foreach ($a['zeilen'] as $z) {
            $basis = $z['referenz'] !== '' ? 'r:' . $z['referenz']
                : 'h:' . sha1(implode('|', [$z['datum'], number_format($z['betrag'], 2, '.', ''), $z['gegenseite'], $z['zweck']]));
            $gesehen[$basis] = ($gesehen[$basis] ?? 0) + 1;
            $zeilen[] = $z + ['schluessel' => mb_substr($basis . ($gesehen[$basis] > 1 ? '#' . $gesehen[$basis] : ''), 0, 80)];
        }

        $vorhanden = $zeilen ? array_flip(array_map(fn ($b) => $b->get('schluessel'), iterator_to_array(
            $this->entityManager->getRDBRepository('BetreuungBuchung')->select(['id', 'schluessel'])
                ->where(['postenId' => $po->getId(), 'schluessel' => array_column($zeilen, 'schluessel')])->find()))) : [];
        $neu = 0;
        $ohne = 0;

        foreach ($zeilen as $z) {
            if (isset($vorhanden[$z['schluessel']])) {
                continue;
            }

            [$kategorie, $zahlungId] = $this->vorschlag($po, $z);
            $partner = $this->ibanZuordnung->finde($z['iban']);
            $this->entityManager->createEntity('BetreuungBuchung', [
                'partnerType' => $partner['typ'] ?? null, 'partnerId' => $partner['id'] ?? null,
                'postenId' => $po->getId(), 'datum' => $z['datum'], 'valuta' => $z['valuta'], 'betrag' => $z['betrag'],
                'gegenseite' => mb_substr($z['gegenseite'], 0, 200), 'iban' => mb_substr($z['iban'], 0, 40),
                'verwendungszweck' => $z['zweck'], 'kategorie' => $kategorie, 'zahlungId' => $zahlungId,
                'herkunft' => 'Import', 'schluessel' => $z['schluessel'],
            ]);
            $neu++;
            $kategorie === '' && $ohne++;
        }

        $saldo = null;

        if ($a['saldo']) {
            $da = $this->entityManager->getRDBRepository('BetreuungVermoegensstand')
                ->where(['postenId' => $po->getId(), 'stichtag' => $a['saldo']['datum']])->findOne();
            $da || $this->entityManager->createEntity('BetreuungVermoegensstand', ['postenId' => $po->getId(),
                'stichtag' => $a['saldo']['datum'], 'betrag' => $a['saldo']['betrag'], 'description' => 'Aus dem Kontoauszug übernommen.']);
            $saldo = date('d.m.Y', strtotime($a['saldo']['datum'])) . ': ' . number_format($a['saldo']['betrag'], 2, ',', '.') . ' €';
        }

        $neu && $this->verlauf->eintrag($po->get('betreuterId'), 'Kontoauszug eingelesen: ' . $po->get('name') . ', ' . $neu
            . ($neu === 1 ? ' neue Kontobewegung' : ' neue Kontobewegungen'));

        return ['format' => $a['format'], 'neu' => $neu, 'doppelt' => count($zeilen) - $neu, 'ohneKategorie' => $ohne, 'saldo' => $saldo];
    }

    /**
     * Buchungen eines Postens im Zeitraum (neueste zuerst) mit Bestand am Vortag und am Ende – für das Panel.
     *
     * @return array<string, mixed>
     */
    public function liste(string $postenId, string $von, string $bis): array
    {
        $po = $this->entityManager->getEntityById('BetreuungVermoegen', $postenId) ?? throw new NotFound();

        if (!$this->acl->checkEntityRead($po)) {
            throw new Forbidden();
        }

        $zeilen = [];

        foreach ($this->entityManager->getRDBRepository('BetreuungBuchung')->where(['postenId' => $postenId, 'datum>=' => $von, 'datum<=' => $bis])
            ->order('datum', 'DESC')->order('createdAt', 'DESC')->find() as $b) {
            $zeilen[] = ['id' => $b->getId(), 'datum' => $b->get('datum'), 'betrag' => (float) $b->get('betrag'),
                'gegenseite' => (string) $b->get('gegenseite'), 'zweck' => (string) $b->get('verwendungszweck'),
                'kategorie' => (string) $b->get('kategorie'), 'herkunft' => (string) $b->get('herkunft'),
                'zahlungId' => $b->get('zahlungId'), 'zahlungName' => $b->get('zahlungId') ? (string) $this->entityManager
                    ->getEntityById('BetreuungZahlung', $b->get('zahlungId'))?->get('name') : null,
                'belegId' => $b->get('belegId'), 'belegName' => $b->get('belegId') ? (string) $this->entityManager
                    ->getEntityById('Document', $b->get('belegId'))?->get('name') : null,
                'iban' => Iban::kompakt((string) $b->get('iban')), 'partnerTyp' => $b->get('partnerType'), 'partnerId' => $b->get('partnerId'),
                'partnerName' => $b->get('partnerId') ? (string) $this->entityManager
                    ->getEntityById((string) $b->get('partnerType'), (string) $b->get('partnerId'))?->get('name') : null,
                'darf' => $this->acl->checkEntityEdit($b)];
        }

        return ['anfang' => $this->bestand($postenId, date('Y-m-d', strtotime("$von -1 day"))), 'ende' => $this->bestand($postenId, $bis),
            'kasse' => $po->get('art') === 'Bargeld', 'buchungen' => $zeilen,
            'darfBuchen' => $this->acl->checkEntityEdit($po) && $this->acl->checkScope('BetreuungBuchung', Acl\Table::ACTION_CREATE)];
    }

    /** Buchung im Kassenbuch (Betrag: Eingang positiv, Ausgabe negativ); gibt die ID zurück. */
    public function kasse(string $postenId, stdClass $d): string
    {
        $po = $this->posten($postenId);
        $betrag = round((float) ($d->betrag ?? 0), 2);
        $datum = Kontoauszug::datum((string) ($d->datum ?? ''));

        if (!$datum || $betrag == 0.0) {
            throw new BadRequest('Datum und Betrag angeben.');
        }

        return $this->entityManager->createEntity('BetreuungBuchung', [
            'postenId' => $po->getId(), 'datum' => $datum, 'betrag' => $betrag,
            'gegenseite' => mb_substr(trim((string) ($d->gegenseite ?? '')), 0, 200),
            'verwendungszweck' => trim((string) ($d->zweck ?? '')), 'kategorie' => (string) ($d->kategorie ?? ''),
            'belegId' => ($d->belegId ?? null) ?: null, 'herkunft' => 'Kasse',
        ])->getId();
    }

    /**
     * Bestand am Ende eines Tages: letzter Stand bis dahin plus spätere Buchungen; ohne früheren Stand rückwärts vom ersten
     * späteren; ohne jeden Stand die Summe der Buchungen (z. B. Barkasse ab 0).
     */
    public function bestand(string $postenId, string $tag): float
    {
        $staende = $this->entityManager->getRDBRepository('BetreuungVermoegensstand');
        $frueher = $staende->where(['postenId' => $postenId, 'stichtag<=' => $tag])->order('stichtag', 'DESC')->order('createdAt', 'DESC')->findOne();
        $spaeter = $frueher ? null : $staende->where(['postenId' => $postenId, 'stichtag>' => $tag])->order('stichtag')->findOne();
        $summe = fn (array $w) => array_sum(array_map(fn ($b) => (float) $b->get('betrag'), iterator_to_array(
            $this->entityManager->getRDBRepository('BetreuungBuchung')->select(['id', 'betrag'])->where(['postenId' => $postenId] + $w)->find())));

        return round(match (true) {
            (bool) $frueher => (float) $frueher->get('betrag') + $summe(['datum>' => $frueher->get('stichtag'), 'datum<=' => $tag]),
            (bool) $spaeter => (float) $spaeter->get('betrag') - $summe(['datum>' => $tag, 'datum<=' => $spaeter->get('stichtag')]),
            default => $summe(['datum<=' => $tag]),
        }, 2);
    }

    /**
     * Kategorie (und regelmäßige Zahlung) für einen Umsatz: eigenes Konto → Umbuchung; passende regelmäßige Zahlung;
     * frühere Zuordnung derselben IBAN bzw. Gegenseite; Stichwörter.
     *
     * @param array{datum: string, betrag: float, gegenseite: string, iban: string, zweck: string} $z
     * @return array{0: string, 1: ?string}
     */
    public function vorschlag(Entity $po, array $z): array
    {
        $personId = (string) $po->get('betreuterId');
        $eigene = $this->entityManager->getRDBRepository('BetreuungVermoegen')->where(['betreuterId' => $personId, 'id!=' => $po->getId()])->find();
        $text = mb_strtolower($z['gegenseite'] . ' ' . $z['zweck']);
        $iban = Iban::kompakt($z['iban']);

        foreach ($eigene as $e) {
            if ($iban !== '' && Iban::kompakt((string) ($e->get('iban') ?: $e->get('nummer'))) === $iban) {
                return [self::UMBUCHUNG, null];
            }
        }

        if ($z['betrag'] < 0 && preg_match(self::BARGELD, $text)) {
            $kasse = array_filter(iterator_to_array($eigene), fn ($e) => $e->get('art') === 'Bargeld');

            return [$kasse ? self::UMBUCHUNG : 'Persönlicher Bedarf, Taschengeld', null];
        }

        if ($zahlung = $this->zahlung($personId, $z, $text)) {
            if ((string) $zahlung->get('kategorie') !== '') {
                return [(string) $zahlung->get('kategorie'), $zahlung->getId()];
            }
        }

        $repo = $this->entityManager->getRDBRepository('BetreuungBuchung');
        $frueher = $iban !== ''
            ? ($repo->where(['iban' => [$iban, $z['iban']], 'kategorie!=' => '', 'betreuterId' => $personId])->order('datum', 'DESC')->findOne()
                ?? $repo->where(['iban' => [$iban, $z['iban']], 'kategorie!=' => ''])->order('datum', 'DESC')->findOne())
            : null;
        $frueher ??= trim($z['gegenseite']) !== ''
            ? $repo->where(['gegenseite' => trim($z['gegenseite']), 'kategorie!=' => '', 'betreuterId' => $personId])->order('datum', 'DESC')->findOne()
            : null;

        if ($frueher && $frueher->get('kategorie') !== self::UMBUCHUNG) {
            return [(string) $frueher->get('kategorie'), $zahlung?->getId()];
        }

        foreach (self::STICHWOERTER as [$richtung, $muster, $kategorie]) {
            if ($richtung * $z['betrag'] > 0 && preg_match($muster, $text)) {
                return [$kategorie, $zahlung?->getId()];
            }
        }

        return ['', $zahlung?->getId()];
    }

    /** Regelmäßige Zahlung zum Umsatz: gleiche Richtung, läuft am Tag, Betrag gleich (oder ±5 % und Name passt). */
    private function zahlung(string $personId, array $z, string $text): ?Entity
    {
        $kandidaten = $this->entityManager->getRDBRepository('BetreuungZahlung')->where([
            'betreuterId' => $personId,
            'richtung' => $z['betrag'] > 0 ? 'Einnahme' : 'Ausgabe',
            'OR' => [['beginn' => null], ['beginn<=' => $z['datum']]],
            'AND' => [['OR' => [['ende' => null], ['ende>=' => $z['datum']]]]],
        ])->find();
        $betrag = abs($z['betrag']);
        $ungefaehr = null;

        foreach ($kandidaten as $k) {
            $soll = (float) $k->get('betrag');

            if (abs($soll - $betrag) < 0.01) {
                return $k;
            }

            $partner = $k->get('partnerId') && $k->get('partnerType')
                ? (string) $this->entityManager->getEntityById($k->get('partnerType'), $k->get('partnerId'))?->get('name') : '';
            $woerter = array_filter(preg_split('/[^\pL\pN]+/u', mb_strtolower($k->get('name') . ' ' . $partner)) ?: [], fn ($w) => mb_strlen($w) >= 4);

            if ($soll > 0 && abs($soll - $betrag) / $soll <= 0.05 && array_filter($woerter, fn ($w) => str_contains($text, $w))) {
                $ungefaehr ??= $k;
            }
        }

        return $ungefaehr;
    }

    private function posten(string $id): Entity
    {
        $po = $this->entityManager->getEntityById('BetreuungVermoegen', $id) ?? throw new NotFound();

        if (!$this->acl->checkEntityEdit($po) || !$this->acl->checkScope('BetreuungBuchung', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        return $po;
    }

}
