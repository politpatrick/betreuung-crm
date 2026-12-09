<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Kalender;

use Espo\Core\Acl;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\ORM\EntityManager;

/**
 * vCard (3.0) der aktiven Beteiligten einer Person fürs Handy-Adressbuch (Plan 2c.13). In der Notiz stehen Rolle und die
 * Person – so, wie die Benutzer:in sie im Kalender-Abo zeigt (Aktenzeichen, Initialen oder Name).
 */
class Vcard
{
    public function __construct(
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
        private Beteiligte $beteiligte,
    ) {}

    /** @return array{0: string, 1: string} Dateiname und Inhalt */
    public function fuer(string $personId): array
    {
        $p = $this->entityManager->getEntityById('Betreuter', $personId) ?? throw new NotFound();

        if (!$this->acl->checkEntityRead($p)) {
            throw new Forbidden();
        }

        $user = $this->entityManager->getEntityById('User', $this->user->getId()) ?? $this->user;
        $bezeichnung = KalenderAbo::bezeichnung($p, KalenderAbo::anzeigeVon($user));
        $t = fn ($s) => KalenderAbo::text(trim((string) $s));
        $karten = '';

        foreach ($this->beteiligte->liste($p->getId()) as $z) {
            $e = $z['aktiv'] ? $this->entityManager->getEntityById($z['typ'], $z['id']) : null;

            if (!$e || !$this->acl->checkEntityRead($e)) {
                continue;
            }

            $kontakt = $z['typ'] === 'Contact';
            $zeilen = ['BEGIN:VCARD', 'VERSION:3.0',
                'N:' . ($kontakt ? $t($e->get('lastName')) . ';' . $t($e->get('firstName')) . ';;;' : ';;;;'),
                'FN:' . $t($z['name'])];
            $org = $kontakt ? $e->get('accountName') : $z['name'];
            $org && $zeilen[] = 'ORG:' . $t($org);
            $kontakt || $zeilen[] = 'X-ABShowAs:COMPANY';
            $z['telefon'] !== '' && $zeilen[] = 'TEL;TYPE=WORK,VOICE:' . $t($z['telefon']);
            $z['email'] !== '' && $zeilen[] = 'EMAIL;TYPE=INTERNET:' . $t($z['email']);

            if (trim($e->get('addressStreet') . $e->get('addressCity')) !== '') {
                $zeilen[] = 'ADR;TYPE=WORK:;;' . implode(';', array_map($t, [$e->get('addressStreet'), $e->get('addressCity'),
                    $e->get('addressState'), $e->get('addressPostalCode'), $e->get('addressCountry')]));
            }

            $rolle = $z['rolle'] . ($z['zusatz'] !== '' ? ' (' . $z['zusatz'] . ')' : '');
            $zeilen = [...$zeilen, 'NOTE:' . $t(trim($rolle . ' – ' . $bezeichnung, ' –')), 'CATEGORIES:Betreuung', 'END:VCARD'];
            $karten .= implode('', array_map(fn ($x) => KalenderAbo::falten($x) . "\r\n", $zeilen));
        }

        $datei = 'Kontakte_' . trim((string) preg_replace('/[^\pL\pN._-]+/u', '_', str_replace('/', '-', $bezeichnung)), '_') . '.vcf';

        return [$datei, $karten];
    }
}
