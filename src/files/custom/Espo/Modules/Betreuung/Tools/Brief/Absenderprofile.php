<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Brief;

use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Onlyoffice\DocxBriefkopf;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Absenderprofile (Plan 2c.7): Büro, je Betreuer:in, Verein – mit Absenderangaben, Logo und Briefkopf (Word). Im
 * Briefdialog wählbar; ohne zugeordnete Benutzer für alle, sonst nur für diese. Die Profilangaben werden zu
 * absender.*; Briefkopf und Logo setzt DocxBriefkopf in den Brief.
 */
class Absenderprofile
{
    public const ENTITY = 'BetreuungAbsenderprofil';

    public function __construct(
        private EntityManager $entityManager,
        private DocxBriefkopf $briefkopf,
    ) {}

    /**
     * Profile für den Benutzer; Standard: eigenes Standardprofil vor dem allgemeinen.
     *
     * @return list<array{id: string, name: string, standard: bool}>
     */
    public function fuerBenutzer(User $user): array
    {
        $liste = [];

        foreach ($this->entityManager->getRDBRepository(self::ENTITY)->where(['aktiv' => true])->order('name')->find() as $pr) {
            $ids = $this->entityManager->getRDBRepository(self::ENTITY)->getRelation($pr, 'benutzer')->find();
            $ids = array_map(fn ($u) => $u->getId(), iterator_to_array($ids));

            if ($ids && !in_array($user->getId(), $ids, true)) {
                continue;
            }

            $liste[] = ['id' => $pr->getId(), 'name' => (string) $pr->get('name'), 'standard' => false,
                'rang' => $pr->get('standard') ? ($ids ? 0 : 1) : 2];
        }

        $standard = $liste ? min(array_column($liste, 'rang')) : 2;
        $gesetzt = false;

        foreach ($liste as &$l) {
            $l['standard'] = !$gesetzt && $standard < 2 && $l['rang'] === $standard;
            $gesetzt = $gesetzt || $l['standard'];
            unset($l['rang']);
        }

        return $liste;
    }

    /**
     * Platzhalter aus dem Profil. Name und Anschrift ersetzen die des Benutzers nur, wenn der Benutzer Absender ist;
     * Organisation, Internet, Bank und Fußzeile gelten immer.
     *
     * @param array<string, string> $werte bisherige Platzhalter
     * @return array<string, string>
     */
    public function werte(?Entity $profil, array $werte, bool $benutzerIstAbsender): array
    {
        $f = fn (string $feld) => trim((string) $profil?->get($feld));
        $neu = ['absender.organisation' => $f('organisation'), 'absender.web' => $f('web'), 'absender.bank' => $f('bankverbindung'),
            'absender.fusszeile' => $f('fusszeile'), 'absender.profil' => $f('name')];

        if ($profil && $benutzerIstAbsender) {
            $plzOrt = trim($f('plz') . ' ' . $f('ort'));
            $ersetzen = ['absender.name' => $f('absenderName'), 'absender.zusatz' => $f('zusatz'), 'absender.strasse' => $f('strasse'),
                'absender.plzOrt' => $plzOrt, 'absender.ort' => $f('ort'), 'absender.telefon' => $f('telefon'),
                'absender.telefonZeile' => $f('telefon') !== '' ? 'Tel. ' . $f('telefon') : '', 'absender.email' => $f('email')];

            foreach ($ersetzen as $k => $v) {
                $v !== '' && $neu[$k] = $v;
            }
        }

        return $neu + $werte;
    }

    /** Briefkopf des Profils (vor dem Füllen der Platzhalter). */
    public function briefkopf(string $docx, ?Entity $profil): string
    {
        $kopf = $this->anhang($profil, 'briefkopfId');

        return $kopf !== null ? $this->briefkopf->briefkopf($docx, $kopf) : $docx;
    }

    /** Logo des Profils für {{absender.logo}}; ohne Logo verschwindet der Platzhalter. */
    public function logo(string $docx, ?Entity $profil): string
    {
        $att = $profil?->get('logoId') ? $this->entityManager->getEntityById('Attachment', $profil->get('logoId')) : null;
        $endung = $att ? strtolower(pathinfo((string) $att->get('name'), PATHINFO_EXTENSION))
            ?: (string) preg_replace('#^image/#', '', (string) $att->get('type')) : null;

        return $this->briefkopf->logo($docx, $this->anhang($profil, 'logoId'), $endung);
    }

    private function anhang(?Entity $profil, string $feld): ?string
    {
        $att = $profil?->get($feld) ? $this->entityManager->getEntityById('Attachment', $profil->get($feld)) : null;
        $inhalt = $att ? $this->entityManager->getRDBRepository('Attachment')->getContents($att) : '';

        return $inhalt !== '' ? $inhalt : null;
    }
}
