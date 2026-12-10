<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Vertretung;

use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\ORM\Repository\Option\SaveOption;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Protokoll\Verlauf;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Vertretung (Plan 14d): Von „von“ bis „bis“ ist die Vertreter:in Mitglied in den Teams der vertretenen Person und sieht
 * deren Akten mit den Rechten der eigenen Rolle. Entzogen werden danach nur Teams, die die Vertretung selbst hinzugefügt
 * hat (hinzugefuegteTeams) – braucht eine andere laufende Vertretung derselben Vertreter:in das Team, geht es auf diese
 * über. Zuständigkeit für Aufgaben bleibt; die offenen Aufgaben bis zum Ende zeigt aufgaben(). Beim Ende bekommt die
 * vertretene Person den Hinweis auf den Übergabebericht (Uebergabe).
 */
class Vertretungen
{
    public const GEPLANT = 'Geplant';
    public const AKTIV = 'Aktiv';
    public const BEENDET = 'Beendet';

    public function __construct(
        private EntityManager $entityManager,
        private Uebergabe $uebergabe,
    ) {}

    /** Ohne Admin-Recht nur die eigene Vertretung eintragen bzw. ändern. */
    public static function darfAnlegen(User $user, Entity $v): void
    {
        if (!$user->isAdmin() && $v->get('vertretenerId') !== $user->getId()) {
            throw new Forbidden('Ohne Admin-Recht kannst du nur deine eigene Vertretung eintragen.');
        }
    }

    /** Pflichtangaben prüfen, Name und Zuständigkeit setzen (vor dem Speichern). */
    public function vorbereiten(Entity $v): void
    {
        if (!$v->get('vertretenerId') || !$v->get('vertreterId') || !$v->get('von') || !$v->get('bis')) {
            throw new BadRequest('Vertretene Person, Vertretung, von und bis angeben.');
        }

        if ($v->get('vertretenerId') === $v->get('vertreterId')) {
            throw new BadRequest('Vertretene Person und Vertretung müssen verschieden sein.');
        }

        if ($v->get('bis') < $v->get('von')) {
            throw new BadRequest('„bis“ liegt vor „von“.');
        }

        $name = fn (string $feld) => (string) $this->entityManager->getEntityById('User', (string) $v->get($feld . 'Id'))?->get('name');
        $v->set([
            'name' => $name('vertretener') . ' durch ' . $name('vertreter') . ', ' . Verlauf::datum($v->get('von')) . '–' . Verlauf::datum($v->get('bis')),
            'assignedUserId' => $v->get('vertretenerId'),
        ]);
    }

    /** Täglich: alle nicht beendeten Vertretungen beginnen bzw. beenden. */
    public function abgleichen(?string $heute = null): void
    {
        foreach ($this->entityManager->getRDBRepository('BetreuungVertretung')->where(['status!=' => self::BEENDET])->order('von')->find() as $v) {
            $this->pruefen($v, $heute);
        }
    }

    public function pruefen(Entity $v, ?string $heute = null): void
    {
        $heute ??= date('Y-m-d');
        $soll = $v->get('von') <= $heute && $heute <= $v->get('bis');

        if ($soll && $v->get('status') !== self::AKTIV) {
            $this->beginnen($v);
        } elseif (!$soll && $v->get('status') === self::AKTIV) {
            $this->beenden($v, $heute > $v->get('bis') ? self::BEENDET : self::GEPLANT);
        } elseif (!$soll && $v->get('status') !== self::BEENDET && $heute > $v->get('bis')) {
            $this->speichern($v, ['status' => self::BEENDET]);
        }
    }

    /** Teams entziehen (auch beim Löschen einer laufenden Vertretung). */
    public function beenden(Entity $v, string $status = self::BEENDET): void
    {
        $this->entziehen($v, (string) $v->get('vertreterId'));

        $this->entityManager->getEntityById('BetreuungVertretung', $v->getId())
            && $this->speichern($v, ['status' => $status, 'hinzugefuegteTeams' => []]);

        // Übergabe (Plan 29): die vertretene Person erfährt, was in ihren Akten geschehen ist
        if ($status === self::BEENDET && $v->get('vertretenerId')) {
            $n = $this->uebergabe->bericht($v)['anzahl'];
            $this->entityManager->createEntity('Notification', [
                'type' => 'Message',
                'userId' => $v->get('vertretenerId'),
                'message' => 'Die Vertretung durch ' . $v->get('vertreterName') . ' bis ' . Verlauf::datum($v->get('bis')) . ' ist beendet. '
                    . 'Übergabebericht mit ' . $n . ' Eintr' . ($n === 1 ? 'ag' : 'ägen') . ': Vertretungen › ' . $v->get('name') . '.',
            ]);
        }
    }

    /** Laufende Vertretung mit anderen Personen: der bisherigen Vertreter:in den Zugang entziehen, neu beginnen. */
    public function personenGeaendert(Entity $v, string $bisherigerVertreterId): void
    {
        $this->entziehen($v, $bisherigerVertreterId);
        $this->speichern($v, ['status' => self::GEPLANT, 'hinzugefuegteTeams' => []]);
        $this->pruefen($v);
    }

    private function entziehen(Entity $v, string $vertreterId): void
    {
        $vertreter = $this->entityManager->getEntityById('User', $vertreterId);
        $teams = $vertreter ? $this->entityManager->getRDBRepository('User')->getRelation($vertreter, 'teams') : null;

        foreach ((array) $v->get('hinzugefuegteTeams') as $teamId) {
            $weiter = $this->andereLaufende($v, $vertreterId, $teamId);

            if ($weiter) {
                $this->speichern($weiter, ['hinzugefuegteTeams' => [...(array) $weiter->get('hinzugefuegteTeams'), $teamId]]);
            } else {
                $teams?->unrelateById($teamId);
            }
        }
    }

    /**
     * Offene Aufgaben der vertretenen Person, fällig bis zum Ende der Vertretung (überfällige zuerst), soweit lesbar.
     *
     * @return list<Entity>
     */
    public function aufgaben(Entity $v): array
    {
        return array_values(iterator_to_array($this->entityManager->getRDBRepository('Task')->where([
            'assignedUserId' => $v->get('vertretenerId'),
            'status!=' => ['Completed', 'Canceled', 'Deferred'],
            'OR' => [['dateEndDate<=' => $v->get('bis')], ['dateEnd<=' => $v->get('bis') . ' 23:59:59']],
        ])->order('dateEndDate')->order('dateEnd')->limit(0, 200)->find()));
    }

    /**
     * Laufende Vertretungen, die diese Person übernommen hat (Dashlet).
     *
     * @return list<array{id: string, name: string, bis: string}>
     */
    public function fuer(User $user): array
    {
        return array_values(array_map(fn ($v) => ['id' => $v->getId(), 'name' => (string) $v->get('name'), 'bis' => (string) $v->get('bis')],
            iterator_to_array($this->entityManager->getRDBRepository('BetreuungVertretung')
                ->where(['vertreterId' => $user->getId(), 'status' => self::AKTIV])->order('bis')->find())));
    }

    private function beginnen(Entity $v): void
    {
        $repo = $this->entityManager->getRDBRepository('User');
        $vertretener = $this->entityManager->getEntityById('User', (string) $v->get('vertretenerId'));
        $vertreter = $this->entityManager->getEntityById('User', (string) $v->get('vertreterId'));

        if (!$vertretener || !$vertreter) {
            return;
        }

        $hat = array_map(fn ($t) => $t->getId(), iterator_to_array($repo->getRelation($vertreter, 'teams')->find()));
        $neu = array_values(array_diff(array_map(fn ($t) => $t->getId(), iterator_to_array($repo->getRelation($vertretener, 'teams')->find())), $hat));

        foreach ($neu as $teamId) {
            $repo->getRelation($vertreter, 'teams')->relateById($teamId);
        }

        $this->speichern($v, ['status' => self::AKTIV, 'hinzugefuegteTeams' => $neu]);
        $this->entityManager->createEntity('Notification', [
            'type' => 'Message',
            'userId' => $vertreter->getId(),
            'message' => 'Du vertrittst ' . $vertretener->get('name') . ' bis ' . Verlauf::datum($v->get('bis'))
                . ' und siehst bis dahin deren Akten. Offene Aufgaben: Vertretungen › ' . $v->get('name') . '.',
        ]);
    }

    private function andereLaufende(Entity $v, string $vertreterId, string $teamId): ?Entity
    {
        foreach ($this->entityManager->getRDBRepository('BetreuungVertretung')
            ->where(['vertreterId' => $vertreterId, 'status' => self::AKTIV, 'id!=' => $v->getId()])->find() as $andere) {
            $vertretener = $this->entityManager->getEntityById('User', (string) $andere->get('vertretenerId'));

            if ($vertretener && $this->entityManager->getRDBRepository('User')->getRelation($vertretener, 'teams')->isRelatedById($teamId)) {
                return $andere;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $werte */
    private function speichern(Entity $v, array $werte): void
    {
        $v->set($werte);
        $this->entityManager->saveEntity($v, [SaveOption::SKIP_HOOKS => true, SaveOption::SILENT => true]);
    }
}
