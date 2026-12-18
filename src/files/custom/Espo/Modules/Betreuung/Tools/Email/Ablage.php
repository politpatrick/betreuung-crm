<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Email;

use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Mail\Importer\Data;
use Espo\Core\Mail\Importer;
use Espo\Core\Mail\Importer\DuplicateFinder;
use Espo\Core\Mail\MessageWrapper;
use Espo\Core\Mail\Parsers\MailMimeParser;
use Espo\Entities\Email;
use Espo\Entities\User;
use Espo\ORM\EntityManager;

/**
 * E-Mail per Drag-and-Drop in die Akte (Plan 35): eine .eml (Apple Mail, Outlook für Mac, Thunderbird, Outlook im Web)
 * wird mit EspoCRMs Mail-Import eingelesen – wie beim Abruf aus dem Postfach, mit Anhängen; dieselbe Mail (Message-ID)
 * ergibt kein Duplikat – und der Person bzw. dem Vorgang zugeordnet. Danach legt sie der Job wie jede zugeordnete Mail in
 * paperless ab (Archiv). Outlook für Windows liefert .msg; das kommt mit dem Outlook-Add-in (Plan 34).
 */
class Ablage
{
    private const OLE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    public function __construct(
        private EntityManager $entityManager,
        private MailMimeParser $parser,
        private Importer $importer,
        private DuplicateFinder $duplicateFinder,
        private User $user,
    ) {}

    /**
     * @return array{emailId: string, neu: bool, name: string}
     * @throws BadRequest
     */
    public function ablegen(string $dateiname, string $inhalt, string $betreuterId, ?string $vorgangId): array
    {
        if (str_starts_with($inhalt, self::OLE) || str_ends_with(mb_strtolower($dateiname), '.msg')) {
            throw new BadRequest('„' . $dateiname . '“ kommt aus Outlook für Windows (.msg) und lässt sich noch nicht ablegen. '
                . 'Bitte die Mail an das Postfach des Büros weiterleiten oder in Outlook im Web „Herunterladen“ (.eml) nutzen.');
        }

        $kopf = substr($inhalt, 0, (int) (strpos($inhalt, "\r\n\r\n") ?: strpos($inhalt, "\n\n") ?: 0));

        if (!preg_match('/^(From|Subject|Message-ID|Date):/mi', $kopf)) {
            throw new BadRequest('„' . $dateiname . '“ ist keine E-Mail (.eml).');
        }

        $person = $this->entityManager->getEntityById('Betreuter', $betreuterId) ?? throw new BadRequest('Unbekannte Person.');
        $vorgang = $vorgangId ? $this->entityManager->getEntityById('Case', $vorgangId) : null;
        $beginn = gmdate('Y-m-d H:i:s');

        $nachricht = new MessageWrapper(0, null, $this->parser, $inhalt);
        // wie EspoCRMs EML-Import: Duplikat vorab über die Message-ID, ohne Sperre; nur neue Mails gehen durch den Importer
        $email = $this->vorhanden($nachricht) ?? $this->importer->import($nachricht,
            Data::create()->withAssignedUserId($this->user->getId())->withTeamIdList($person->getLinkMultipleIdList('teams')));

        if (!$email) {
            throw new BadRequest('„' . $dateiname . '“ wurde vom Büro selbst gesendet und liegt schon vor.');
        }

        $email->set(['betreuterId' => $person->getId(), 'vorgangId' => $vorgang?->getId(),
            'parentType' => $vorgang ? 'Case' : 'Betreuter', 'parentId' => $vorgang?->getId() ?? $person->getId()]);
        $this->entityManager->saveEntity($email);

        return ['emailId' => $email->getId(), 'neu' => (string) $email->get('createdAt') >= $beginn, 'name' => (string) $email->get('name')];
    }

    private function vorhanden(MessageWrapper $nachricht): ?Email
    {
        $messageId = $this->parser->getMessageId($nachricht);

        if (!$messageId) {
            return null;
        }

        $neu = $this->entityManager->getRDBRepositoryByClass(Email::class)->getNew();
        $neu->setMessageId($messageId);

        return $this->duplicateFinder->find($neu, $nachricht);
    }
}
