<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Kalender;

use Espo\Core\ORM\Repository\Option\SaveOption;
use Espo\Core\Utils\Config;
use Espo\Entities\User;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Kalender-Abo (Plan 2c.13): ICS-Datei mit den eigenen Terminen und offenen Aufgaben mit Frist, abrufbar ohne Anmeldung
 * über einen geheimen Link je Benutzer:in. Gespeichert wird nur der SHA-256 des Schlüssels – der Link ist nur beim
 * Erzeugen sichtbar; neu erzeugen widerruft den alten. Die betreute Person erscheint je Einstellung als Aktenzeichen,
 * Initialen oder Name; Notizen stehen nie im Abo, der Ort nur bei „Name“.
 */
class KalenderAbo
{
    public const ANZEIGEN = ['aktenzeichen', 'initialen', 'name'];
    private const TERMINE = ['Meeting', 'Call'];
    private const AUFGABE_OFFEN_NICHT = ['Completed', 'Canceled', 'Deferred'];

    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
    ) {}

    public static function anzeigeVon(Entity $user): string
    {
        return in_array($user->get('betreuungKalenderAnzeige'), self::ANZEIGEN, true) ? $user->get('betreuungKalenderAnzeige') : 'aktenzeichen';
    }

    /** So erscheint die Person nach außen: Aktenzeichen (ohne: Initialen), „K. K. (Az)“ oder der Name. */
    public static function bezeichnung(Entity $person, string $anzeige): string
    {
        $initialen = implode(' ', array_map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)) . '.',
            array_filter([trim((string) $person->get('firstName')), trim((string) $person->get('lastName'))])));
        $az = trim((string) $person->get('aktenzeichen'));

        return match ($anzeige) {
            'name' => (string) $person->get('name'),
            'initialen' => $az !== '' ? "$initialen ($az)" : $initialen,
            default => $az !== '' ? $az : $initialen,
        };
    }

    /** Neuer Schlüssel für den Link (der alte gilt nicht mehr). */
    public function neu(User $user): string
    {
        $token = bin2hex(random_bytes(24));
        $this->speichern($user, ['betreuungKalenderHash' => hash('sha256', $token)]);

        return $token;
    }

    public function aus(User $user): void
    {
        $this->speichern($user, ['betreuungKalenderHash' => null]);
    }

    public function anzeige(User $user, string $anzeige): void
    {
        $this->speichern($user, ['betreuungKalenderAnzeige' => in_array($anzeige, self::ANZEIGEN, true) ? $anzeige : 'aktenzeichen']);
    }

    /** ICS zum Schlüssel; null, wenn der Link nicht (mehr) gilt. */
    public function ics(string $token): ?string
    {
        $user = strlen($token) >= 40 ? $this->entityManager->getRDBRepository('User')
            ->where(['betreuungKalenderHash' => hash('sha256', $token), 'isActive' => true])->findOne() : null;

        if (!$user) {
            return null;
        }

        $anzeige = self::anzeigeVon($user);
        $jetzt = gmdate('Ymd\THis\Z');
        $site = rtrim((string) $this->config->get('siteUrl'), '/');
        $zeilen = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Betreuung//EspoCRM//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:Betreuung – ' . $user->get('name'), 'REFRESH-INTERVAL;VALUE=DURATION:PT30M', 'X-PUBLISHED-TTL:PT30M'];

        foreach (self::TERMINE as $typ) {
            if (!$this->entityManager->hasRepository($typ)) {
                continue;
            }

            $termine = $this->entityManager->getRDBRepository($typ)->distinct()->leftJoin('users')
                ->where([
                    'OR' => [['assignedUserId' => $user->getId()], ['users.id' => $user->getId()]],
                    'status!=' => 'Not Held',
                    'dateStart>=' => gmdate('Y-m-d H:i:s', strtotime('-60 days')),
                    'dateStart<=' => gmdate('Y-m-d H:i:s', strtotime('+400 days')),
                ])->find();

            foreach ($termine as $m) {
                $person = $m->get('parentType') === 'Betreuter' ? $this->entityManager->getEntityById('Betreuter', (string) $m->get('parentId')) : null;
                $art = trim((string) $m->get('kontaktart')) ?: ($typ === 'Call' ? 'Telefonat' : 'Termin');
                $titel = $person ? $art . ' – ' . self::bezeichnung($person, $anzeige) : (string) $m->get('name');
                $zeilen = [...$zeilen, 'BEGIN:VEVENT', "UID:{$m->getId()}@betreuung", "DTSTAMP:$jetzt",
                    'DTSTART:' . $this->utc($m->get('dateStart')), 'DTEND:' . $this->utc($m->get('dateEnd') ?: $m->get('dateStart')),
                    'SUMMARY:' . $this->text($titel)];

                if ($anzeige === 'name' && trim((string) $m->get('ort')) !== '') {
                    $zeilen[] = 'LOCATION:' . $this->text((string) $m->get('ort'));
                }

                $zeilen = [...$zeilen, ...($site ? ["URL:$site/#$typ/view/{$m->getId()}"] : []), 'END:VEVENT'];
            }
        }

        $aufgaben = $this->entityManager->getRDBRepository('Task')->where([
            'assignedUserId' => $user->getId(),
            'status!=' => self::AUFGABE_OFFEN_NICHT,
            'OR' => [['dateEndDate!=' => null], ['dateEnd!=' => null]],
        ])->find();

        foreach ($aufgaben as $a) {
            $tag = $a->get('dateEndDate') ?: substr((string) $a->get('dateEnd'), 0, 10);
            $pid = $a->get('betreuterId') ?: ($a->get('parentType') === 'Betreuter' ? $a->get('parentId') : null);
            $person = $pid ? $this->entityManager->getEntityById('Betreuter', (string) $pid) : null;
            $zeilen = [...$zeilen, 'BEGIN:VEVENT', "UID:{$a->getId()}@betreuung", "DTSTAMP:$jetzt",
                'DTSTART;VALUE=DATE:' . str_replace('-', '', $tag),
                'DTEND;VALUE=DATE:' . date('Ymd', strtotime("$tag +1 day")),
                'SUMMARY:' . $this->text($this->ersetzt((string) $a->get('name'), $person, $anzeige)),
                'TRANSP:TRANSPARENT', 'CATEGORIES:Frist', ...($site ? ["URL:$site/#Task/view/{$a->getId()}"] : []), 'END:VEVENT'];
        }

        $zeilen[] = 'END:VCALENDAR';

        return implode('', array_map(fn ($z) => self::falten($z) . "\r\n", $zeilen));
    }

    /** Zeilen nach RFC 5545/2426 auf 75 Bytes falten (an UTF-8-Zeichengrenzen). */
    public static function falten(string $zeile): string
    {
        $teile = [];

        while (strlen($zeile) > 75) {
            $n = 75 - ($teile ? 1 : 0);

            while ($n > 0 && (ord($zeile[$n]) & 0xC0) === 0x80) {
                $n--;
            }

            $teile[] = substr($zeile, 0, $n);
            $zeile = substr($zeile, $n);
        }

        $teile[] = $zeile;

        return implode("\r\n ", $teile);
    }

    public static function text(string $s): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $s);
    }

    /** Aufgabentitel: Name der Person (ganz, dann Nach-/Vorname) durch ihre Bezeichnung ersetzen. */
    private function ersetzt(string $titel, ?Entity $person, string $anzeige): string
    {
        if (!$person || $anzeige === 'name') {
            return $titel;
        }

        $ersatz = self::bezeichnung($person, $anzeige);

        foreach (array_filter([(string) $person->get('name'), (string) $person->get('lastName'), (string) $person->get('firstName')],
            fn ($w) => mb_strlen(trim($w)) >= 3) as $w) {
            $titel = (string) preg_replace('/(?<!\pL)' . preg_quote(trim($w), '/') . '(?!\pL)/iu', $ersatz, $titel);
        }

        return $titel;
    }

    private function utc(?string $datum): string
    {
        return gmdate('Ymd\THis\Z', strtotime($datum . ' UTC'));
    }

    /** @param array<string, mixed> $werte */
    private function speichern(User $user, array $werte): void
    {
        $u = $this->entityManager->getEntityById('User', $user->getId());
        $u->set($werte);
        $this->entityManager->saveEntity($u, [SaveOption::SKIP_HOOKS => true, SaveOption::SILENT => true]);
        $user->set($werte);
    }
}
