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
use Espo\Core\Exceptions\Forbidden;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Brief\Absenderprofile;
use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Brief\Serienbrief as Tool;
use Espo\ORM\EntityManager;

/**
 * Serienbrief (Plan 13c), je nach Route:
 * GET  Betreuung/serienbrief/optionen – Briefvorlagen, Rollen, Absenderprofile
 * POST Betreuung/serienbrief/vorschau {ziel, rolle, auswahl, personIds} – Paare Person/Empfänger
 * POST Betreuung/serienbrief/briefe {vorlageId, betreff, profilId, paare} – eine Portion Briefe
 * POST Betreuung/serienbrief/sammeln {pdfIds, name} – Sammel-PDF
 * POST Betreuung/serienbrief/senden {emailIds} – E-Mail-Entwürfe senden
 */
class Serienbrief implements Action
{
    public function __construct(
        private Tool $serienbrief,
        private Beteiligte $beteiligte,
        private Absenderprofile $absenderprofile,
        private EntityManager $entityManager,
        private Acl $acl,
        private User $user,
    ) {}

    public function process(Request $request): Response
    {
        if (!$this->acl->checkScope('Document', Acl\Table::ACTION_CREATE) || !$this->acl->checkScope('Betreuter', Acl\Table::ACTION_READ)) {
            throw new Forbidden();
        }

        $pfad = $request->getResourcePath();
        $d = $request->getMethod() === 'POST' ? $request->getParsedBody() : new \stdClass();

        return ResponseComposer::json(match (true) {
            str_ends_with($pfad, '/vorschau') => $this->serienbrief->vorschau($d),
            str_ends_with($pfad, '/briefe') => $this->serienbrief->briefe($d),
            str_ends_with($pfad, '/sammeln') => $this->serienbrief->sammeln($d),
            str_ends_with($pfad, '/senden') => $this->serienbrief->senden(array_map('strval', (array) ($d->emailIds ?? []))),
            default => $this->optionen(),
        });
    }

    /** @return array<string, mixed> */
    private function optionen(): array
    {
        $vorlagen = [];

        foreach ($this->entityManager->getRDBRepository(BriefService::VORLAGE)->where(['dateiId!=' => null])->order('name')->find() as $v) {
            $this->acl->checkEntityRead($v) && $vorlagen[] = ['id' => $v->getId(), 'name' => (string) $v->get('name')];
        }

        return ['vorlagen' => $vorlagen, 'rollen' => array_values($this->beteiligte->rollen()),
            'profile' => $this->absenderprofile->fuerBenutzer($this->user), 'email' => $this->acl->checkScope('Email', Acl\Table::ACTION_CREATE)];
    }
}
