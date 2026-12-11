<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Api;

use Espo\Core\Acl;
use Espo\Core\Api\Action;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Api\ResponseComposer;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;
use Espo\Core\Utils\Config;
use Espo\Entities\Attachment;
use Espo\Entities\Email as EmailEntity;
use Espo\Modules\Betreuung\Tools\Email\Fax;
use Espo\Modules\Betreuung\Tools\Email\Zuordnung;
use Espo\Modules\Betreuung\Tools\Onlyoffice\OnlyofficeService;
use Espo\ORM\EntityManager;

/**
 * E-Mail in der Akte (Plan 12), je nach Route:
 * GET  Betreuung/email/offen – eingehende Mails ohne Akte (90 Tage) mit Vorschlägen
 * GET  Betreuung/email/:id/vorschlaege – Vorschläge für eine Mail
 * POST Betreuung/email/:id/zuordnen {betreuterId, vorgangId} – Akte (und Vorgang) zuordnen
 * GET  Betreuung/person/:id/versand – Betreff und Empfänger für „E-Mail schreiben“
 * GET  Betreuung/person/:id/faxversand – dasselbe für „Als Fax senden“ (Mail-zu-Fax-Adressen, Plan 34)
 * POST Betreuung/dokument/:id/mailanhang {pdf} – Kopie der Datei als Anhang für eine neue Mail (Office auf Wunsch als PDF)
 */
class Email implements Action
{
    private const OFFICE = ['doc', 'docx', 'odt', 'rtf', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp'];

    public function __construct(
        private Zuordnung $zuordnung,
        private EntityManager $entityManager,
        private Acl $acl,
        private OnlyofficeService $onlyoffice,
        private Fax $fax,
        private Config $config,
    ) {}

    public function process(Request $request): Response
    {
        $pfad = $request->getResourcePath();
        $id = (string) $request->getRouteParam('id');

        return ResponseComposer::json(match (true) {
            str_ends_with($pfad, '/offen') => $this->offen(),
            str_ends_with($pfad, '/vorschlaege') => ['vorschlaege' => $this->zuordnung->vorschlaege($this->email($id))],
            str_ends_with($pfad, '/zuordnen') => $this->zuordnen($id, $request->getParsedBody()),
            str_ends_with($pfad, '/faxversand') => $this->faxversand($id),
            str_ends_with($pfad, '/versand') => $this->versand($id),
            str_ends_with($pfad, '/mailanhang') => $this->anhang($id, !empty($request->getParsedBody()->pdf)),
            default => throw new NotFound(),
        });
    }

    private function email(string $id, bool $bearbeiten = false): EmailEntity
    {
        $email = $this->entityManager->getEntityById('Email', $id) ?? throw new NotFound();

        if (!$email instanceof EmailEntity || !($bearbeiten ? $this->acl->checkEntityEdit($email) : $this->acl->checkEntityRead($email))) {
            throw new Forbidden();
        }

        return $email;
    }

    /** @return list<array<string, mixed>> */
    private function offen(): array
    {
        $liste = [];
        $mails = $this->entityManager->getRDBRepository('Email')->where([
            'status' => EmailEntity::STATUS_ARCHIVED,
            'betreuterId' => null,
            'dateSent>=' => date('Y-m-d H:i:s', strtotime('-90 days')),
        ])->order('dateSent', 'DESC')->limit(0, 100)->find();

        foreach ($mails as $m) {
            if ($m instanceof EmailEntity && $this->acl->checkEntityRead($m)) {
                $liste[] = ['id' => $m->getId(), 'betreff' => (string) $m->get('name'), 'von' => (string) $m->getFromAddress(),
                    'datum' => (string) $m->get('dateSent'), 'anhaenge' => count($m->getLinkMultipleIdList('attachments')),
                    'vorschlaege' => $this->zuordnung->vorschlaege($m)];
            }
        }

        return $liste;
    }

    /** @return array{betreuterId: string} */
    private function zuordnen(string $id, \stdClass $d): array
    {
        $personId = (string) ($d->betreuterId ?? '') ?: throw new BadRequest('Bitte eine Person wählen.');
        $this->zuordnung->zuordnen($this->email($id, true), $personId, ((string) ($d->vorgangId ?? '')) ?: null);

        return ['betreuterId' => $personId];
    }

    /** @return array<string, mixed> */
    private function versand(string $personId): array
    {
        $p = $this->entityManager->getEntityById('Betreuter', $personId) ?? throw new NotFound();

        if (!$this->acl->checkEntityRead($p) || !$this->acl->checkScope('Email', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        return $this->zuordnung->versand($personId) + ['personId' => $p->getId(), 'name' => (string) $p->get('name')];
    }

    /** @return array{id: string, name: string, personId: ?string} */
    /** @return array<string, mixed> */
    private function faxversand(string $personId): array
    {
        $muster = trim((string) $this->config->get('betreuungFaxVersand'));

        if ($muster === '') {
            throw new BadRequest('Für „Als Fax senden“ fehlt die Mail-zu-Fax-Adresse (Administration → E-Mail → Eingangswege).');
        }

        $p = $this->entityManager->getEntityById('Betreuter', $personId) ?? throw new NotFound();

        if (!$this->acl->checkEntityRead($p) || !$this->acl->checkScope('Email', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        return $this->fax->versand($personId, $muster) + ['personId' => $p->getId(), 'name' => (string) $p->get('name')];
    }

    private function anhang(string $dokumentId, bool $pdf): array
    {
        $doc = $this->entityManager->getEntityById('Document', $dokumentId) ?? throw new NotFound();
        $datei = $doc->get('fileId') ? $this->entityManager->getEntityById('Attachment', $doc->get('fileId')) : null;

        if (!$this->acl->checkEntityRead($doc) || !$this->acl->checkScope('Email', Acl\Table::ACTION_CREATE)) {
            throw new Forbidden();
        }

        if (!$datei instanceof Attachment) {
            throw new BadRequest('Das Dokument hat keine Datei.');
        }

        $name = (string) $datei->get('name');
        $office = in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::OFFICE, true);
        $kopie = $this->entityManager->getNewEntity('Attachment');
        $kopie->set([
            'name' => $pdf && $office ? pathinfo($name, PATHINFO_FILENAME) . '.pdf' : $name,
            'type' => $pdf && $office ? 'application/pdf' : $datei->get('type'),
            'role' => Attachment::ROLE_ATTACHMENT,
            'parentType' => 'Email',
            'field' => 'attachments',
            'contents' => $pdf && $office ? $this->onlyoffice->zuPdf($datei)
                : $this->entityManager->getRDBRepository('Attachment')->getContents($datei),
        ]);
        $this->entityManager->saveEntity($kopie);
        $person = $this->entityManager->getRDBRepository('Document')->getRelation($doc, 'betreute')->findOne();

        return ['id' => $kopie->getId(), 'name' => (string) $kopie->get('name'), 'personId' => $person?->getId()];
    }
}
