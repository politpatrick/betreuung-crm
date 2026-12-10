<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Vertretung;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Utils\Config;
use Espo\Core\Utils\Language;
use Espo\Modules\Betreuung\Tools\Akte\Aktenauszug;
use Espo\Modules\Betreuung\Tools\Onlyoffice\OnlyofficeService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Übergabebericht einer Vertretung (Plan 29): Was die Vertreter:in von „von“ bis „bis“ in den Akten der vertretenen
 * Person (zuständig = vertretene Person) getan hat – Aufgaben angelegt und erledigt, Kontaktnachweise, Dokumente,
 * gesendete E-Mails, Einschätzungen und Änderungen an der Akte (Änderungsprotokoll), je Akte nach Zeit geordnet.
 * Nicht eigens mitgeschrieben, sondern aus den vorhandenen Daten gelesen; gilt darum auch rückwirkend. Als PDF ein
 * Dokument der vertretenen Person, verknüpft mit allen Akten des Berichts (steht dort unter Dokumente).
 */
class Uebergabe
{
    public function __construct(
        private EntityManager $entityManager,
        private Language $language,
        private Config $config,
        private OnlyofficeService $onlyoffice,
    ) {}

    /**
     * @return array{akten: list<array{personId: string, name: string, aktenzeichen: string,
     *     eintraege: list<array{datum: string, art: string, text: string, typ: string, id: string}>}>, anzahl: int}
     */
    public function bericht(Entity $v): array
    {
        $wer = (string) $v->get('vertreterId');
        [$von, $bis] = $this->zeitraum((string) $v->get('von'), (string) ($v->get('bis') ?: date('Y-m-d')));
        $personen = [];

        foreach ($this->entityManager->getRDBRepository('Betreuter')->where(['assignedUserId' => $v->get('vertretenerId')])->order('name')->find() as $p) {
            $personen[$p->getId()] = ['personId' => $p->getId(), 'name' => (string) $p->get('name'),
                'aktenzeichen' => (string) $p->get('aktenzeichen'), 'eintraege' => []];
        }

        if (!$personen || !$wer) {
            return ['akten' => [], 'anzahl' => 0];
        }

        $ids = array_keys($personen);
        $vorgaenge = [];

        foreach ($this->entityManager->getRDBRepository('Case')->select(['id', 'betreuterId'])->where(['betreuterId' => $ids])->find() as $c) {
            $vorgaenge[$c->getId()] = (string) $c->get('betreuterId');
        }

        $neu = ['createdById' => $wer, 'createdAt>=' => $von, 'createdAt<=' => $bis];
        $add = function (?string $personId, string $datum, string $art, string $text, Entity $e) use (&$personen) {
            isset($personen[$personId]) && $personen[$personId]['eintraege'][] = ['datum' => $datum, 'art' => $art, 'text' => $text,
                'typ' => $e->getEntityType(), 'id' => $e->getId()];
        };

        foreach ($this->entityManager->getRDBRepository('Task')->where($neu + ['betreuterId' => $ids])->find() as $a) {
            $faellig = $a->get('dateEndDate') ?: substr((string) $a->get('dateEnd'), 0, 10);
            $add($a->get('betreuterId'), (string) $a->get('createdAt'), 'Aufgabe angelegt',
                $a->get('name') . ($faellig ? ' (fällig ' . date('d.m.Y', (int) strtotime($faellig)) . ')' : ''), $a);
        }

        foreach ($this->entityManager->getRDBRepository('Task')->where(['modifiedById' => $wer, 'status' => 'Completed',
            'dateCompleted>=' => $von, 'dateCompleted<=' => $bis, 'betreuterId' => $ids])->find() as $a) {
            $add($a->get('betreuterId'), (string) $a->get('dateCompleted'), 'Aufgabe erledigt',
                $a->get('name') . ($a->get('ergebnis') ? ' – ' . $a->get('ergebnis') : ''), $a);
        }

        foreach (['Meeting', 'Call'] as $typ) {
            foreach ($this->entityManager->getRDBRepository($typ)->where($neu + ['OR' => [['parentType' => 'Betreuter', 'parentId' => $ids],
                ['parentType' => 'Case', 'parentId' => array_keys($vorgaenge) ?: ['-']]]])->find() as $m) {
                $person = $m->get('parentType') === 'Case' ? ($vorgaenge[$m->get('parentId')] ?? null) : $m->get('parentId');
                $art = $typ === 'Call' ? 'Telefonat' : ($m->get('kontaktart') ?: 'Termin');
                $add($person, (string) $m->get('createdAt'), 'Kontaktnachweis', "$art: " . $m->get('name'), $m);
            }
        }

        foreach ($this->entityManager->getRDBRepository('Document')->distinct()->join('betreute')
            ->where($neu + ['betreute.id' => $ids])->find() as $d) {
            foreach ($this->entityManager->getRDBRepository('Document')->getRelation($d, 'betreute')->select(['id'])->find() as $p) {
                $add($p->getId(), (string) $d->get('createdAt'), 'Dokument', (string) $d->get('name'), $d);
            }
        }

        foreach ($this->entityManager->getRDBRepository('Email')->where($neu + ['status' => 'Sent', 'betreuterId' => $ids])->find() as $m) {
            $add($m->get('betreuterId'), (string) $m->get('createdAt'), 'E-Mail gesendet', (string) $m->get('name'), $m);
        }

        foreach ($this->entityManager->getRDBRepository('BetreuungMerkmal')->where($neu + ['betreuterId' => $ids])->find() as $m) {
            $add($m->get('betreuterId'), (string) $m->get('createdAt'), 'Einschätzung', $m->get('merkmal') . ': ' . $m->get('istStand'), $m);
        }

        foreach ($this->entityManager->getRDBRepository('Note')->where($neu + ['type' => 'Update', 'parentType' => 'Betreuter',
            'parentId' => $ids])->find() as $n) {
            $felder = (array) (json_decode((string) json_encode($n->get('data')), true)['fields'] ?? []);
            $add($n->get('parentId'), (string) $n->get('createdAt'), 'Akte geändert',
                implode(', ', array_map(fn ($f) => $this->language->translateLabel((string) $f, 'fields', 'Betreuter'), $felder)), $n);
        }

        $akten = array_values(array_filter($personen, fn ($p) => $p['eintraege']));

        foreach ($akten as &$a) {
            usort($a['eintraege'], fn ($x, $y) => [$x['datum'], $x['art']] <=> [$y['datum'], $y['art']]);
        }

        return ['akten' => $akten, 'anzahl' => array_sum(array_map(fn ($a) => count($a['eintraege']), $akten))];
    }

    /** Bericht als PDF-Dokument (intern) ablegen. */
    public function erstellen(Entity $v): Entity
    {
        $akten = array_column($this->bericht($v)['akten'], 'personId');
        $html = $this->entityManager->createEntity('Attachment', ['name' => 'Uebergabebericht.html', 'type' => 'text/html',
            'role' => 'Attachment', 'contents' => $this->html($v)]);

        try {
            $pdf = $this->onlyoffice->zuPdf($html);
        } finally {
            $this->entityManager->removeEntity($html);
        }

        $name = 'Übergabebericht – ' . $v->get('name') . ' – ' . date('d.m.Y');
        $teams = [];

        foreach ($akten as $id) {
            $teams = [...$teams, ...($this->entityManager->getEntityById('Betreuter', $id)?->getLinkMultipleIdList('teams') ?? [])];
        }

        $att = $this->entityManager->createEntity('Attachment', ['name' => preg_replace('/[\/\\\\:*?"<>|]+/', '-', $name) . '.pdf',
            'type' => 'application/pdf', 'role' => 'Attachment', 'relatedType' => 'Document', 'field' => 'file', 'contents' => $pdf]);
        $doc = $this->entityManager->createEntity('Document', ['name' => $name, 'fileId' => $att->getId(), 'status' => 'Active',
            'betreuteIds' => $akten, 'richtung' => 'Intern', 'dokumentDatum' => date('Y-m-d'),
            'assignedUserId' => $v->get('vertretenerId'), 'teamsIds' => array_values(array_unique($teams))]);
        $this->entityManager->saveEntity($att->set('relatedId', $doc->getId()));

        return $doc;
    }

    /** Bericht als HTML (für das PDF über ONLYOFFICE). */
    public function html(Entity $v): string
    {
        $b = $this->bericht($v);
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $zone = new DateTimeZone($this->config->get('timeZone') ?: 'UTC');
        $zeit = fn (string $utc) => (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($zone)->format('d.m.Y H:i');
        $kopf = '<h1>Übergabebericht</h1><p class="klein">Vertretung von ' . $e($v->get('vertretenerName')) . ' durch '
            . $e($v->get('vertreterName')) . ', ' . $e(date('d.m.Y', (int) strtotime((string) $v->get('von')))) . ' bis '
            . $e(date('d.m.Y', (int) strtotime((string) ($v->get('bis') ?: date('Y-m-d'))))) . ($v->get('anlass') ? ' (' . $e($v->get('anlass')) . ')' : '')
            . ' – ' . $b['anzahl'] . ($b['anzahl'] === 1 ? ' Eintrag' : ' Einträge') . ', erstellt am ' . date('d.m.Y') . '</p>';
        $akten = array_map(fn ($a) => '<h2>' . $e($a['name']) . ($a['aktenzeichen'] ? ' – Az. ' . $e($a['aktenzeichen']) : '') . '</h2>'
            . '<table class="liste"><tr><th>Zeit</th><th>Art</th><th>Was</th></tr>' . implode('', array_map(fn ($x) => '<tr><td>'
                . $e($zeit($x['datum'])) . '</td><td>' . $e($x['art']) . '</td><td>' . $e($x['text']) . '</td></tr>', $a['eintraege'])) . '</table>',
            $b['akten']);

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Übergabebericht</title><style>' . Aktenauszug::STIL
            . '</style></head><body>' . $kopf . (implode('', $akten) ?: '<p>In der Vertretung wurde in den Akten nichts erfasst.</p>') . '</body></html>';
    }

    /** @return array{string, string} Beginn und Ende in UTC (Tage in der Zeitzone des Büros) */
    private function zeitraum(string $von, string $bis): array
    {
        $zone = new DateTimeZone($this->config->get('timeZone') ?: 'UTC');
        $utc = new DateTimeZone('UTC');

        return [(new DateTimeImmutable("$von 00:00:00", $zone))->setTimezone($utc)->format('Y-m-d H:i:s'),
            (new DateTimeImmutable("$bis 23:59:59", $zone))->setTimezone($utc)->format('Y-m-d H:i:s')];
    }
}
