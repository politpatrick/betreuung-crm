<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Haushaltsbuch;

use Espo\Core\Acl;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Onlyoffice\OnlyofficeService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Quittung zu einer Kassenbuchung (Plan 2c.14) als PDF-Dokument bei der Person; wird Beleg der Buchung, wenn sie noch
 * keinen hat. Bei einer Auszahlung bestätigt die empfangende Person (ohne Gegenseite: die betreute Person) mit Unterschrift.
 */
class Quittung
{
    private const STIL = 'body{font-family:Arial,sans-serif;font-size:11pt;margin:2cm}h1{font-size:18pt;margin:0 0 18pt}'
        . 'table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:6pt 8pt;border-bottom:1px solid #ccc;vertical-align:top}'
        . 'th{width:30%;color:#555;font-weight:normal}.betrag{font-size:16pt;font-weight:bold}.unterschrift{margin-top:48pt;width:45%;'
        . 'display:inline-block;border-top:1px solid #000;padding-top:4pt;font-size:9pt;margin-right:8%}';

    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
        private OnlyofficeService $onlyoffice,
    ) {}

    public function html(Entity $b): string
    {
        $p = $this->entityManager->getEntityById('Betreuter', (string) $b->get('betreuterId'));
        $person = (string) $p?->get('name');
        $betrag = (float) $b->get('betrag');
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $auszahlung = $betrag < 0;
        $empfaenger = $auszahlung ? (trim((string) $b->get('gegenseite')) ?: $person) : (string) $this->user->get('name') . ' (für ' . $person . ')';
        $von = $auszahlung ? (string) $this->user->get('name') . ' (für ' . $person . ')' : (trim((string) $b->get('gegenseite')) ?: '–');
        $zeile = fn ($k, $v) => '<tr><th>' . $e($k) . '</th><td>' . $v . '</td></tr>';

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Quittung</title><style>' . self::STIL . '</style></head><body>'
            . '<h1>Quittung</h1><table>'
            . $zeile('Betrag', '<span class="betrag">' . number_format(abs($betrag), 2, ',', '.') . ' €</span> (bar)')
            . $zeile('Datum', date('d.m.Y', strtotime((string) $b->get('datum'))))
            . $zeile('Zweck', nl2br($e($b->get('verwendungszweck') ?: $b->get('kategorie') ?: '–')))
            . $zeile('Erhalten von', $e($von))
            . $zeile('Empfangen durch', $e($empfaenger))
            . $zeile('Betreute Person', $e($person) . ($p?->get('aktenzeichen') ? ' · Az. ' . $e($p->get('aktenzeichen')) : ''))
            . '</table><p>Den oben genannten Betrag in bar erhalten zu haben, bestätigt:</p>'
            . '<div class="unterschrift">Ort, Datum</div><div class="unterschrift">Unterschrift ' . $e($empfaenger) . '</div>'
            . '</body></html>';
    }

    /** PDF-Dokument erzeugen und (wenn leer) als Beleg eintragen. */
    public function erstellen(string $buchungId): Entity
    {
        $b = $this->entityManager->getEntityById('BetreuungBuchung', $buchungId) ?? throw new NotFound();

        if (!$this->acl->checkEntityEdit($b) || !$this->acl->checkScope('Document', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        $html = $this->entityManager->createEntity('Attachment', ['name' => 'Quittung.html', 'type' => 'text/html',
            'role' => 'Attachment', 'contents' => $this->html($b)]);

        try {
            $pdf = $this->onlyoffice->zuPdf($html);
        } finally {
            $this->entityManager->removeEntity($html);
        }

        $p = $this->entityManager->getEntityById('Betreuter', (string) $b->get('betreuterId'));
        $name = 'Quittung ' . number_format(abs((float) $b->get('betrag')), 2, ',', '.') . ' € – ' . date('d.m.Y', strtotime((string) $b->get('datum')));
        $att = $this->entityManager->createEntity('Attachment', ['name' => str_replace(['/', '€'], ['-', 'EUR'], $name) . '.pdf',
            'type' => 'application/pdf', 'role' => 'Attachment', 'relatedType' => 'Document', 'field' => 'file', 'contents' => $pdf]);
        $doc = $this->entityManager->createEntity('Document', ['name' => $name, 'fileId' => $att->getId(), 'status' => 'Active',
            'betreuteIds' => $p ? [$p->getId()] : [], 'richtung' => 'Intern', 'dokumentDatum' => $b->get('datum'),
            'assignedUserId' => $this->user->getId(), 'teamsIds' => $p?->getLinkMultipleIdList('teams') ?? []]);
        $this->entityManager->saveEntity($att->set('relatedId', $doc->getId()));

        if (!$b->get('belegId')) {
            $this->entityManager->saveEntity($b->set('belegId', $doc->getId()));
        }

        return $doc;
    }
}
