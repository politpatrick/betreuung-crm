<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Erstgespraech;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Utils\Config;
use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Vorgaenge\Themen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use stdClass;

/**
 * Erstgespräch (Plan 2b.7, Formular „Erstgespräch und Stammblatt“ Teil A): speichert Sicht der Person und Absprachen in
 * die Akte, legt den Termin „Erstgespräch“ (stattgefunden) mit Ankommen (A2) und Akutcheck (A4) an, je Thema mit
 * Handlungsbedarf eine Aufgabe an der Stammblatt-Zeile bzw. im Themen-Vorgang, auf Wunsch den nächsten Termin.
 * Platzhalter für die Vorlage „Erstgespräch“ (Teil A und C).
 */
class Erstgespraech
{
    public const KONTAKTART = 'Erstgespräch';
    public const FRISTART = 'Akutcheck';
    /** Akut-Aufgabe ohne eigene Frist: in drei Tagen */
    private const TAGE = 3;
    private const FRISTEN_C3 = ['Anfangsbericht', 'Vermögensverzeichnis', 'Ablauf/Verlängerung', 'Widerspruchsfrist', 'Klagefrist'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Config $config,
        private Themen $themen,
    ) {}

    /** @return array{ankommen: list<string>, akutcheck: list<array{thema: string, bereich?: string, merkmal?: string}>, personFelder: list<string>} */
    public function katalog(): array
    {
        return (array) $this->metadata->get(['app', 'betreuungErstgespraech']);
    }

    /**
     * @return array{termin: string, aufgaben: int, naechsterTermin: ?string}
     */
    public function speichern(Entity $person, stdClass $d): array
    {
        $k = $this->katalog();

        foreach ($k['personFelder'] as $feld) {
            property_exists($d->person ?? new stdClass(), $feld)
                && $person->set($feld, is_string($d->person->$feld) ? (trim($d->person->$feld) ?: null) : $d->person->$feld);
        }

        $this->entityManager->saveEntity($person);

        $themen = array_column($k['akutcheck'], null, 'thema');
        $akut = array_values(array_filter(array_map(fn ($a) => (object) $a, (array) ($d->akut ?? [])), fn ($a) => isset($themen[$a->thema ?? ''])));
        $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d->datum ?? '')) ? $d->datum : date('Y-m-d');
        $dauer = max(0, (int) ($d->dauer ?? 0));
        $zeit = $this->zeitraum($datum, (string) ($d->uhrzeit ?? ''), $dauer ?: 60);

        $termin = $this->entityManager->createEntity('Meeting', $zeit + [
            'name' => 'Erstgespräch',
            'kontaktart' => self::KONTAKTART,
            'leitfaden' => 'Erstgespräch',
            'status' => 'Held',
            'parentType' => 'Betreuter',
            'parentId' => $person->getId(),
            'ort' => trim((string) ($d->ort ?? '')) ?: null,
            'weitereAnwesende' => trim((string) ($d->anwesende ?? '')) ?: null,
            'ankommen' => array_values(array_intersect($k['ankommen'], (array) ($d->ankommen ?? []))),
            'akutcheck' => array_map(fn ($a) => ['thema' => $a->thema, 'bedarf' => (bool) ($a->bedarf ?? false),
                'schritt' => trim((string) ($a->schritt ?? '')), 'frist' => $a->frist ?? null], $akut),
            'zusagen' => trim((string) ($d->zusagen ?? '')) ?: null,
            'eindruck' => trim((string) ($d->eindruck ?? '')) ?: null,
            'description' => $dauer ? "Dauer: $dauer Minuten" : null,
            'assignedUserId' => $person->get('assignedUserId'),
            'teamsIds' => $person->getLinkMultipleIdList('teams'),
        ]);

        $n = 0;

        foreach ($akut as $a) {
            if (empty($a->bedarf)) {
                continue;
            }

            $z = $themen[$a->thema];
            $vorgang = isset($z['bereich']) ? $this->themen->offenerVorgang($person->getId(), $z['bereich'], $z['merkmal']) : null;
            $schritt = trim((string) ($a->schritt ?? ''));
            $this->entityManager->createEntity('Task', [
                'name' => mb_substr('Akut: ' . $a->thema . ($schritt !== '' ? ' – ' . $schritt : ''), 0, 255),
                'fristart' => self::FRISTART,
                'priority' => 'High',
                'status' => 'Not Started',
                'dateEndDate' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($a->frist ?? '')) ? $a->frist
                    : date('Y-m-d', strtotime($datum . ' +' . self::TAGE . ' days')),
                'betreuterId' => $person->getId(),
                'parentType' => $vorgang ? 'Case' : 'Betreuter',
                'parentId' => $vorgang['id'] ?? $person->getId(),
                'stammblattBereich' => $z['bereich'] ?? null,
                'stammblattMerkmal' => $z['merkmal'] ?? null,
                'description' => 'Aus dem Akutcheck des Erstgesprächs am ' . date('d.m.Y', strtotime($datum)) . '.',
                'assignedUserId' => $person->get('assignedUserId'),
                'teamsIds' => $person->getLinkMultipleIdList('teams'),
            ]);
            $n++;
        }

        $naechster = null;

        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?: (\d{2}:\d{2}))?$/', trim((string) ($d->naechsterTermin ?? '')), $m)) {
            $naechster = $this->entityManager->createEntity('Meeting', $this->zeitraum($m[1], $m[2] ?? '', 60) + [
                'name' => 'Persönlicher Kontakt',
                'status' => 'Planned',
                'parentType' => 'Betreuter',
                'parentId' => $person->getId(),
                'assignedUserId' => $person->get('assignedUserId'),
                'teamsIds' => $person->getLinkMultipleIdList('teams'),
            ])->getId();
        }

        return ['termin' => $termin->getId(), 'aufgaben' => $n, 'naechsterTermin' => $naechster];
    }

    /**
     * Platzhalter: erstgespraech.* (letztes Erstgespräch), Tabellen akutcheck (alle Themen), genehmigungen, erstfristen.
     *
     * @return array<string, string|list<array<string, string>>>
     */
    public function platzhalter(Entity $person): array
    {
        $k = $this->katalog();
        $m = $this->entityManager->getRDBRepository('Meeting')
            ->where(['parentType' => 'Betreuter', 'parentId' => $person->getId(), 'kontaktart' => self::KONTAKTART])
            ->order('dateStart', 'DESC')->findOne();
        $d = fn (?string $x) => $x ? date('d.m.Y', strtotime($x)) : '';
        $ergebnis = [];

        foreach ((array) $m?->get('akutcheck') as $a) {
            $a = (object) $a;
            $ergebnis[$a->thema] = $a;
        }

        $tag = $m ? ($m->get('dateStartDate') ?: $this->lokal((string) $m->get('dateStart'))) : null;

        return [
            'erstgespraech.datum' => $d($tag),
            'erstgespraech.ort' => (string) $m?->get('ort'),
            'erstgespraech.dauer' => $m && preg_match('/Dauer: (\d+)/', (string) $m->get('description'), $x) ? $x[1] . ' Minuten' : '',
            'erstgespraech.anwesende' => (string) $m?->get('weitereAnwesende'),
            'erstgespraech.ankommen' => implode("\n", array_map(fn ($a) => (in_array($a, (array) $m?->get('ankommen'), true) ? '☑ ' : '☐ ') . $a,
                $k['ankommen'])),
            'erstgespraech.anfangsberichtFaellig' => $d($this->entityManager->getRDBRepository('Task')
                ->where(['fristart' => 'Anfangsbericht', 'status!=' => 'Canceled', 'OR' => [['betreuterId' => $person->getId()],
                    ['parentType' => 'Betreuter', 'parentId' => $person->getId()]]])->order('dateEndDate')->findOne()?->get('dateEndDate')
                ?? ($person->get('bestellungsdatum') ? date('Y-m-d', strtotime($person->get('bestellungsdatum') . ' +3 months')) : null)),
            'erstgespraech.zusagen' => (string) $m?->get('zusagen'),
            'erstgespraech.eindruck' => (string) $m?->get('eindruck'),
            'akutcheck' => array_map(function ($z) use ($ergebnis, $d) {
                $a = $ergebnis[$z['thema']] ?? null;
                $schritt = trim((string) ($a->schritt ?? ''));

                return ['thema' => $z['thema'],
                    'bedarf' => !$a ? '☐ ja  ☐ nein' : (!empty($a->bedarf) ? '☑ ja  ☐ nein' : '☐ ja  ☑ nein'),
                    'schritt' => $schritt . (!empty($a->frist) ? ' (bis ' . $d($a->frist) . ')' : '')];
            }, $k['akutcheck']),
            'genehmigungen' => array_map(fn ($g) => ['art' => (string) $g->get('art'), 'status' => (string) $g->get('status'),
                'beantragtAm' => $d($g->get('beantragtAm')), 'erteiltAm' => $d($g->get('erteiltAm')), 'gueltigBis' => $d($g->get('gueltigBis'))],
                iterator_to_array($this->entityManager->getRDBRepository('BetreuungGenehmigung')
                    ->where(['betreuterId' => $person->getId()])->order('createdAt')->find())),
            'erstfristen' => array_map(fn ($a) => ['frist' => (string) $a->get('name'), 'faellig' => $d($a->get('dateEndDate')),
                'zustaendig' => (string) $a->get('assignedUserName'), 'erledigt' => $a->get('status') === 'Completed' ? $d($a->get('dateCompleted')) : ''],
                iterator_to_array($this->entityManager->getRDBRepository('Task')
                    ->where(['fristart' => self::FRISTEN_C3, 'status!=' => 'Canceled', 'OR' => [['betreuterId' => $person->getId()],
                        ['parentType' => 'Betreuter', 'parentId' => $person->getId()]]])->order('dateEndDate')->find())),
        ];
    }

    /** @return array<string, mixed> dateStart/dateEnd in UTC (mit Uhrzeit) bzw. ganztägig */
    private function zeitraum(string $datum, string $uhrzeit, int $minuten): array
    {
        if (!preg_match('/^\d{2}:\d{2}$/', $uhrzeit)) {
            return ['isAllDay' => true, 'dateStartDate' => $datum, 'dateEndDate' => $datum];
        }

        $start = new DateTimeImmutable("$datum $uhrzeit", new DateTimeZone($this->config->get('timeZone') ?: 'UTC'));
        $utc = new DateTimeZone('UTC');

        return ['dateStart' => $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            'dateEnd' => $start->modify("+$minuten minutes")->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    private function lokal(string $utc): ?string
    {
        return $utc ? (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($this->config->get('timeZone') ?: 'UTC'))->format('Y-m-d') : null;
    }
}
