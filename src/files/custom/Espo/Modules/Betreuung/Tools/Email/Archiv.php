<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Email;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\ORM\Repository\Option\SaveOption;
use Espo\Core\Utils\Log;
use Espo\Entities\Attachment;
use Espo\Entities\Email;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Paperless\Client;
use Espo\Modules\Betreuung\Tools\Paperless\DokumentArchiv;
use Espo\Modules\Betreuung\Tools\Paperless\Kennzeichen;
use Espo\Modules\Betreuung\Tools\Paperless\KorrespondentSync;
use Espo\Modules\Betreuung\Tools\Paperless\TagSync;
use Espo\ORM\EntityManager;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as Mime;
use Throwable;

/**
 * E-Mail in der Akte (Plan 12): Mails einer Akte (eingehend „Archived“, gesendet „Sent“) kommen als EML nach paperless –
 * abgelegt mit Personen-Tag, Korrespondent (Absender bzw. erster Empfänger aus dem Adressbuch) und Vorgang; Text und
 * Archiv-PDF erzeugen dort Tika und Gotenberg (13d). Anhänge eingehender Mails (PDF, Office, größere Bilder) gehen
 * zusätzlich einzeln in den Posteingang, mit Personen-Tag vorbelegt – Widerspruchsfristen werden wie bei Scans erkannt.
 * Ein Job arbeitet das ab; Fehler (paperless nicht erreichbar) bleiben offen und werden beim nächsten Lauf wiederholt.
 * Dokumenttyp (Plan 30): die EML nach dem Eingangsweg (E-Mail, Fax, eBO); Anhänge von Fax und eBO ebenso, Anhänge
 * gewöhnlicher Mails bekommen keinen Typ (paperless erkennt Bescheid, Rechnung … selbst).
 */
class Archiv
{
    private const OFFICE = ['pdf', 'doc', 'docx', 'odt', 'rtf', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp'];
    private const BILDER = ['png', 'jpg', 'jpeg', 'tif', 'tiff', 'gif', 'webp'];
    /** kleinere Bilder sind meist Logos und Signaturen */
    private const BILD_MINDESTENS = 100000;

    public function __construct(
        private EntityManager $entityManager,
        private Client $client,
        private TagSync $tagSync,
        private KorrespondentSync $korrespondenten,
        private DokumentArchiv $ablage,
        private Log $log,
        private Eingangsweg $eingangsweg,
    ) {}

    public static function geeignet(string $name, string $typ, int $groesse): bool
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($ext, self::OFFICE, true) || $typ === 'application/pdf'
            || ((in_array($ext, self::BILDER, true) || str_starts_with($typ, 'image/')) && $groesse >= self::BILD_MINDESTENS);
    }

    /**
     * Zugeordnete, noch nicht abgelegte Mails (älteste zuerst).
     *
     * @return list<Email>
     */
    public function offene(int $hoechstens = 20): array
    {
        /** @var list<Email> */
        return array_values(iterator_to_array($this->entityManager->getRDBRepository('Email')->where([
            'betreuterId!=' => null,
            'paperlessArchiviertAm' => null,
            'status' => [Email::STATUS_ARCHIVED, Email::STATUS_SENT],
        ])->order('dateSent')->limit(0, $hoechstens)->find()));
    }

    /** Job: offene Mails ablegen, solange paperless verbunden ist. */
    public function abarbeiten(): void
    {
        if (!$this->client->isEnabled()) {
            return;
        }

        foreach ($this->offene() as $email) {
            try {
                $this->archivieren($email);
            } catch (Throwable $e) {
                $this->log->warning('Betreuung: E-Mail ' . $email->getId() . ' nicht in paperless abgelegt: ' . $e->getMessage());
            }
        }
    }

    public function archivieren(Email $email): void
    {
        $person = $this->entityManager->getEntityById('Betreuter', (string) $email->get('betreuterId'));

        if (!$person) {
            return;
        }

        $personTag = (int) ($person->get('paperlessTagId') ?: $this->tagSync->sync($person));
        $eingang = $email->getStatus() === Email::STATUS_ARCHIVED;
        $korrespondent = $this->korrespondent($eingang ? [(string) $email->getFromAddress()] : $email->getToAddressList());
        $titel = mb_substr((string) ($email->get('name') ?: 'E-Mail'), 0, 120);
        $datum = substr((string) ($email->get('dateSent') ?: $email->get('createdAt')), 0, 10) ?: date('Y-m-d');
        $art = $this->eingangsweg->fuer($email);
        $felder = array_filter(['title' => ($art === Eingangsweg::EMAIL ? ($eingang ? 'E-Mail von ' : 'E-Mail an ') : "$art: ") . $titel,
            'created' => $datum, 'correspondent' => $korrespondent, 'document_type' => $this->client->dokumenttypId($art, true)],
            fn ($v) => $v !== null);
        $anhangTyp = Eingangsweg::anhangTyp($art);

        $paperlessId = $this->ablage->hochladen(self::dateiname($titel) . '.eml', $this->eml($email),
            $felder + ['tags' => array_values(array_filter([(int) $this->client->tagId(Kennzeichen::ABLAGE_TAG, true), $personTag]))],
            $email->get('vorgangId'));

        if ($eingang && !$email->get('anhaengeImPosteingang')) {
            foreach ($this->anhaenge($email) as $att) {
                $this->client->upload('documents/post_document/', (string) $att->get('name'),
                    $this->entityManager->getRDBRepository('Attachment')->getContents($att),
                    array_filter(['title' => pathinfo((string) $att->get('name'), PATHINFO_FILENAME), 'created' => $datum,
                        'tags' => [$personTag], 'correspondent' => $korrespondent,
                        'document_type' => $anhangTyp ? $this->client->dokumenttypId($anhangTyp, true) : null], fn ($v) => $v !== null));
            }
        }

        $email->set(['paperlessId' => $paperlessId, 'paperlessArchiviertAm' => date('Y-m-d H:i:s'), 'anhaengeImPosteingang' => $eingang]);
        $this->entityManager->saveEntity($email, [SaveOption::SKIP_HOOKS => true, SaveOption::SILENT => true]);
    }

    /** Die Mail als EML (MIME) mit Kopf, Text und Anhängen. */
    public function eml(Email $email): string
    {
        $m = new Mime();
        $email->getFromAddress() && $m->from(new Address((string) $email->getFromAddress(), (string) $email->get('fromName')));
        $email->getToAddressList() && $m->to(...$email->getToAddressList());
        $email->getCcAddressList() && $m->cc(...$email->getCcAddressList());
        $m->subject((string) $email->get('name'));
        $email->get('dateSent') && $m->date(new DateTimeImmutable((string) $email->get('dateSent'), new DateTimeZone('UTC')));
        $email->get('isHtml') ? $m->html((string) $email->get('body'))->text((string) ($email->get('bodyPlain') ?: strip_tags((string) $email->get('body'))))
            : $m->text((string) ($email->get('body') ?: $email->get('bodyPlain')));

        foreach ($this->dateien($email) as $att) {
            $m->attach($this->entityManager->getRDBRepository('Attachment')->getContents($att), (string) $att->get('name'), (string) $att->get('type'));
        }

        return $m->toString();
    }

    /**
     * Anhänge für den Posteingang: PDF, Office-Dateien, Bilder ab 100 KB.
     *
     * @return list<Attachment>
     */
    public function anhaenge(Email $email): array
    {
        return array_values(array_filter($this->dateien($email),
            fn ($a) => self::geeignet((string) $a->get('name'), (string) $a->get('type'), (int) $a->get('size'))));
    }

    /** @return list<Attachment> */
    private function dateien(Email $email): array
    {
        /** @var list<Attachment> */
        return array_values(iterator_to_array($this->entityManager->getRDBRepository('Attachment')
            ->where(['parentType' => 'Email', 'parentId' => $email->getId(), 'role' => Attachment::ROLE_ATTACHMENT])->order('createdAt')->find()));
    }

    /**
     * paperless-Korrespondent der ersten Adresse, die zu einer Institution oder Kontaktperson gehört.
     *
     * @param list<string> $adressen
     */
    private function korrespondent(array $adressen): ?int
    {
        foreach (array_filter($adressen) as $adresse) {
            $id = $this->entityManager->getRDBRepository('EmailAddress')->where(['lower' => mb_strtolower($adresse)])->findOne()?->getId();

            foreach ($id ? $this->entityManager->getRDBRepository('EntityEmailAddress')->where(['emailAddressId' => $id])->find() : [] as $v) {
                $typ = (string) $v->get('entityType');
                $e = isset(Beteiligte::LINKS[$typ]) ? $this->entityManager->getEntityById($typ, (string) $v->get('entityId')) : null;

                if ($e && in_array($typ, KorrespondentSync::TYPEN, true)) {
                    return (int) ($e->get('paperlessKorrespondentId') ?: $this->korrespondenten->sync($e)) ?: null;
                }
            }
        }

        return null;
    }

    private static function dateiname(string $titel): string
    {
        return trim((string) preg_replace('/[^\pL\pN._ -]+/u', '-', $titel), ' -') ?: 'E-Mail';
    }
}
