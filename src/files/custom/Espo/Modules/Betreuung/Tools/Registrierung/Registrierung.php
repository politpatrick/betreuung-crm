<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Registrierung;

use Espo\Modules\Betreuung\Tools\Fristen\Berichtsfristen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Registrierung als beruflicher Betreuer (Plan 2c.10, §§ 23–25 BtOG): je Registrierung höchstens eine offene Aufgabe je
 * Pflicht (Task.fristFeld „reg:…“), an die Betreuerin bzw. den Betreuer:
 * - reg:vorlage – Führungszeugnis, Schuldnerauskunft und Erklärung alle drei Jahre (§ 25 Abs. 2), sechs Wochen vorher
 * - reg:haftpflicht – Nachweis Berufshaftpflicht vier Wochen vor Verlängerung/Ablauf (§ 23 Abs. 1 Nr. 3)
 * - reg:sachkunde – vollständige Sachkunde binnen eines Jahres (§ 23 Abs. 4), zwei Monate vorher
 * - reg:vbvg – Ergebnis der Feststellung nach § 8 Abs. 3 VBVG mitteilen (§ 25 Abs. 3), binnen 14 Tagen
 * Dazu die halbjährliche Bestandsmeldung (§ 25 Abs. 1) für diese Person. Erledigte Aufgaben schreiben das Datum zurück.
 *
 * Mitteilungen an die Stammbehörde (§ 25 BtOG, Objekt BetreuungMitteilung): je offene Mitteilung (eingetreten, noch nicht
 * mitgeteilt) eine Aufgabe „mit:<id>“, unverzüglich – fällig nach 7 Tagen. Erledigte Pflichtaufgaben (Nachweise,
 * VBVG-Ergebnis, Bestandsmeldung) erscheinen als erledigte Mitteilung im Verlauf.
 */
class Registrierung
{
    public const FRISTART = 'Registrierung (BtOG)';
    private const ERLEDIGT = ['Completed', 'Canceled'];
    /** Aufgabe erledigt → Feld der Registrierung auf heute */
    private const RUECKSCHREIBEN = ['reg:vorlage' => 'nachweisVorgelegtAm', 'reg:vbvg' => 'vbvgMitgeteiltAm', 'reg:sachkunde' => 'sachkundeNachgewiesenAm'];
    /** Erledigte Pflichtaufgabe → Mitteilung im Verlauf */
    private const VERLAUF = ['reg:vorlage' => 'Nachweise (alle drei Jahre)', 'reg:vbvg' => 'Ergebnis Feststellungsverfahren (VBVG)'];
    public const MITTEILUNG = 'BetreuungMitteilung';
    private const MITTEILUNG_TAGE = 7;

    public function __construct(private EntityManager $entityManager) {}

    public function vorbereiten(Entity $r): void
    {
        $u = $r->get('betreuerId') ? $this->entityManager->getEntityById('User', $r->get('betreuerId')) : null;
        $r->set('name', 'Registrierung (BtOG)' . ($u ? ' – ' . $u->get('name') : ''));
        $u && $r->set('assignedUserId', $u->getId());
        $u && !$r->getLinkMultipleIdList('teams') && $u->get('defaultTeamId') && $r->set('teamsIds', [$u->get('defaultTeamId')]);
        $basis = $r->get('nachweisVorgelegtAm') ?: $r->get('registriertAm');
        $r->set('naechsteVorlageBis', $basis ? $this->plus($basis, '+3 years') : null);
    }

    public function aufgaben(Entity $r): void
    {
        $vbvg = $r->get('vbvgFeststellungAm') && !$r->get('vbvgMitgeteiltAm');
        $sachkunde = $r->get('sachkundeVorlaeufig') && !$r->get('sachkundeNachgewiesenAm') && $r->get('registriertAm');

        $this->aufgabe($r, 'reg:vorlage', $r->get('naechsteVorlageBis'), '-6 weeks',
            'Führungszeugnis, Schuldnerverzeichnis-Auskunft und Erklärung vorlegen (§ 25 Abs. 2 BtOG)',
            'Unaufgefordert an die Stammbehörde: Führungszeugnis nach § 30 Abs. 5 BZRG, aktuelle Auskunft aus dem zentralen '
            . 'Schuldnerverzeichnis (§ 882b ZPO) und Erklärung, ob ein Insolvenz-, Ermittlungs- oder Strafverfahren anhängig ist. '
            . 'Erledigen setzt „zuletzt vorgelegt“ auf heute.');
        $this->aufgabe($r, 'reg:haftpflicht', $r->get('haftpflichtBis'), '-4 weeks',
            'Nachweis Berufshaftpflicht prüfen (§ 23 Abs. 1 Nr. 3 BtOG)',
            'Verlängerung bzw. neue Police prüfen: mindestens 250.000 € je Fall, 1 Mio. € je Versicherungsjahr. Neues Datum in der '
            . 'Registrierung eintragen; Wegfall der Versicherung der Stammbehörde unverzüglich mitteilen (§ 25 Abs. 1 BtOG).');
        $this->aufgabe($r, 'reg:sachkunde', $sachkunde ? $this->plus((string) $r->get('registriertAm'), '+1 year') : null, '-2 months',
            'Sachkunde vollständig nachweisen (§ 23 Abs. 4 BtOG)',
            'Binnen eines Jahres ab Registrierung gegenüber der Stammbehörde; Verlängerung nur bei unverschuldeter Verhinderung.');
        $this->aufgabe($r, 'reg:vbvg', $vbvg ? $this->plus((string) $r->get('vbvgFeststellungAm'), '+14 days') : null, '+0 days',
            'Ergebnis der VBVG-Feststellung der Stammbehörde mitteilen (§ 25 Abs. 3 BtOG)',
            'Unaufgefordert mitteilen; Erledigen setzt „Stammbehörde informiert am“ auf heute.');
        $this->bestandsmeldung($r);
    }

    /**
     * Erledigte Registrierungs-Aufgabe: Datum in der Registrierung bzw. Mitteilung setzen (löst die nächste Frist aus),
     * Pflichtmitteilungen in den Verlauf.
     */
    public function erledigt(Entity $aufgabe): void
    {
        $fristFeld = (string) $aufgabe->get('fristFeld');

        if ($aufgabe->get('fristart') === Berichtsfristen::STAMMBEHOERDE) {
            $r = $aufgabe->get('assignedUserId') ? $this->entityManager->getRDBRepository('BetreuungRegistrierung')
                ->where(['betreuerId' => $aufgabe->get('assignedUserId')])->findOne() : null;
            $r && $this->verlauf($r, 'Bestandsmeldung');

            return;
        }

        if (str_starts_with($fristFeld, 'mit:')) {
            $m = $this->entityManager->getEntityById(self::MITTEILUNG, substr($fristFeld, 4));
            $m && !$m->get('mitgeteiltAm') && $this->entityManager->saveEntity($m->set('mitgeteiltAm', date('Y-m-d')));

            return;
        }

        $feld = self::RUECKSCHREIBEN[$fristFeld] ?? null;
        $r = $feld && $aufgabe->get('registrierungId') ? $this->entityManager->getEntityById('BetreuungRegistrierung', $aufgabe->get('registrierungId')) : null;

        $r && $this->entityManager->saveEntity($r->set($feld, date('Y-m-d')));
        $r && isset(self::VERLAUF[$fristFeld]) && $this->verlauf($r, self::VERLAUF[$fristFeld]);
    }

    /** Vor dem Speichern einer Mitteilung: Name, Zuständigkeit und Teams von der Registrierung. */
    public function mitteilungVorbereiten(Entity $m): void
    {
        $r = $m->get('registrierungId') ? $this->entityManager->getEntityById('BetreuungRegistrierung', $m->get('registrierungId')) : null;
        $datum = $m->get('eingetretenAm') ?: $m->get('mitgeteiltAm');
        $m->set('name', $m->get('anlass') . ($datum ? ' – ' . date('d.m.Y', (int) strtotime($datum)) : ''));
        $r && $m->set('assignedUserId', $r->get('betreuerId'));
        $r && !$m->getLinkMultipleIdList('teams') && $m->set('teamsIds', $r->getLinkMultipleIdList('teams'));
    }

    /** Nach dem Speichern bzw. Löschen ($entfernt) einer Mitteilung: ihre Aufgabe anlegen, nachführen, erledigen, abbrechen. */
    public function mitteilungAufgabe(Entity $m, bool $entfernt = false): void
    {
        $offen = $this->entityManager->getRDBRepository('Task')
            ->where(['fristFeld' => 'mit:' . $m->getId(), 'status!=' => self::ERLEDIGT])->findOne();

        if ($entfernt || !$m->get('eingetretenAm') || $m->get('mitgeteiltAm')) {
            $offen && $this->entityManager->saveEntity($offen->set('status', !$entfernt && $m->get('mitgeteiltAm') ? 'Completed' : 'Canceled'));

            return;
        }

        $faellig = $this->plus((string) $m->get('eingetretenAm'), '+' . self::MITTEILUNG_TAGE . ' days');
        $name = 'Mitteilung an die Stammbehörde: ' . $m->get('anlass') . ' (§ 25 BtOG)';

        if ($offen) {
            ($offen->get('dateEndDate') !== $faellig || $offen->get('name') !== $name)
                && $this->entityManager->saveEntity($offen->set(['dateEndDate' => $faellig, 'name' => $name]));

            return;
        }

        $this->entityManager->createEntity('Task', [
            'name' => $name,
            'fristart' => self::FRISTART,
            'fristFeld' => 'mit:' . $m->getId(),
            'registrierungId' => $m->get('registrierungId'),
            'status' => 'Not Started',
            'priority' => 'High',
            'dateEndDate' => $faellig,
            'assignedUserId' => $m->get('assignedUserId'),
            'teamsIds' => $m->getLinkMultipleIdList('teams'),
            'description' => 'Unverzüglich der Stammbehörde mitteilen (§ 25 BtOG). Erledigen setzt „Mitgeteilt am“ auf heute; '
                . 'das Schreiben als Nachweis an der Mitteilung ablegen.',
        ]);
    }

    /** Erledigte Pflichtmitteilung in den Verlauf (einmal je Tag und Anlass). */
    private function verlauf(Entity $r, string $anlass): void
    {
        $heute = date('Y-m-d');

        if (!$this->entityManager->getRDBRepository(self::MITTEILUNG)
            ->where(['registrierungId' => $r->getId(), 'anlass' => $anlass, 'mitgeteiltAm' => $heute])->findOne()) {
            $this->entityManager->createEntity(self::MITTEILUNG, ['registrierungId' => $r->getId(), 'anlass' => $anlass, 'mitgeteiltAm' => $heute]);
        }
    }

    private function aufgabe(Entity $r, string $feld, ?string $frist, string $vorlauf, string $titel, string $beschreibung): void
    {
        $offen = $this->entityManager->getRDBRepository('Task')
            ->where(['registrierungId' => $r->getId(), 'fristFeld' => $feld, 'status!=' => self::ERLEDIGT])->findOne();

        if (!$frist) {
            $offen && $this->entityManager->saveEntity($offen->set('status', 'Canceled'));

            return;
        }

        $faellig = $this->plus($frist, $vorlauf);
        $name = $titel . ' – bis ' . date('d.m.Y', strtotime($frist));

        if ($offen) {
            ($offen->get('dateEndDate') !== $faellig || $offen->get('name') !== $name)
                && $this->entityManager->saveEntity($offen->set(['dateEndDate' => $faellig, 'name' => $name]));

            return;
        }

        $this->entityManager->createEntity('Task', [
            'name' => $name,
            'fristart' => self::FRISTART,
            'fristFeld' => $feld,
            'registrierungId' => $r->getId(),
            'status' => 'Not Started',
            'priority' => 'High',
            'dateEndDate' => $faellig,
            'assignedUserId' => $r->get('betreuerId'),
            'teamsIds' => $r->getLinkMultipleIdList('teams'),
            'description' => $beschreibung,
        ]);
    }

    /** Halbjährliche Bestandsmeldung (§ 25 Abs. 1 BtOG) für die Person sicherstellen. */
    private function bestandsmeldung(Entity $r): void
    {
        $repo = $this->entityManager->getRDBRepository('Task');

        if (!$r->get('betreuerId') || $repo->where(['fristart' => Berichtsfristen::STAMMBEHOERDE, 'assignedUserId' => $r->get('betreuerId'),
            'status!=' => self::ERLEDIGT])->findOne()) {
            return;
        }

        $this->entityManager->createEntity('Task', [
            'name' => Berichtsfristen::STAMMBEHOERDE,
            'fristart' => Berichtsfristen::STAMMBEHOERDE,
            'status' => 'Not Started',
            'dateEndDate' => date('n') < 7 ? date('Y') . '-07-01' : (date('Y') + 1) . '-01-01',
            'assignedUserId' => $r->get('betreuerId'),
            'teamsIds' => $r->getLinkMultipleIdList('teams'),
            'description' => 'Änderungen im Bestand der geführten Betreuungen alle sechs Monate an die Stammbehörde (§ 25 Abs. 1 BtOG): '
                . 'Bestandsliste zum Stichtag erstellen (Betreute Personen → Bestandsliste) und senden. Nach Erledigung entsteht die '
                . 'nächste Meldung ein halbes Jahr später.',
        ]);
    }

    private function plus(string $datum, string $schritt): string
    {
        return date('Y-m-d', (int) strtotime($datum . ' ' . $schritt));
    }
}
