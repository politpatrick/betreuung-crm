<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Brief;

use Espo\Core\Acl;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Entities\Email;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Email\Zuordnung;
use Espo\Modules\Betreuung\Tools\Formulare\PdfFormular;
use Espo\Modules\Betreuung\Tools\Fristen\Betreuungsende;
use Espo\Modules\Betreuung\Tools\Onlyoffice\OnlyofficeService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\Tools\Email\SendService;
use stdClass;
use Throwable;

/**
 * Serienbrief (Plan 13c): eine Briefvorlage für viele Paare aus Person und Empfänger – an die betreuten Personen selbst
 * (Rundschreiben) oder an die aktiven Beteiligten einer Rolle je Akte (Jahresanfrage). Jeder Brief entsteht wie ein
 * Einzelbrief als Dokument in seiner Akte (BriefService). Für die Post kommen die Briefe als PDF (ONLYOFFICE) in ein
 * Sammel-PDF (qpdf); Empfänger „per E-Mail“ bekommen einen E-Mail-Entwurf mit dem Brief als PDF, der nach Durchsicht
 * gesendet wird. Die Oberfläche ruft briefe() in kleinen Portionen auf (ONLYOFFICE braucht je Brief ein, zwei Sekunden).
 */
class Serienbrief
{
    public function __construct(
        private EntityManager $entityManager,
        private BriefService $briefe,
        private Beteiligte $beteiligte,
        private Zuordnung $zuordnung,
        private OnlyofficeService $onlyoffice,
        private PdfFormular $pdf,
        private SendService $sendService,
        private Acl $acl,
        private User $user,
    ) {}

    /**
     * Paare Person/Empfänger. d: ziel (person|rolle), rolle, auswahl (aktiv|meine|liste), personIds.
     *
     * @return list<array{personId: string, personName: string, empfaenger: string, empfaengerName: string, anschrift: bool, email: ?string}>
     */
    public function vorschau(stdClass $d): array
    {
        $rolle = trim((string) ($d->rolle ?? ''));

        if (($d->ziel ?? '') === 'rolle' && $rolle === '') {
            throw new BadRequest('Bitte eine Rolle wählen.');
        }

        $paare = [];

        foreach ($this->personen($d) as $p) {
            if (($d->ziel ?? 'person') !== 'rolle') {
                $paare[] = $this->paar($p, $p);

                continue;
            }

            foreach ($this->beteiligte->liste($p->getId()) as $b) {
                $e = $b['aktiv'] && $b['rolle'] === $rolle ? $this->entityManager->getEntityById($b['typ'], $b['id']) : null;
                $e && $paare[] = $this->paar($p, $e);
            }
        }

        return $paare;
    }

    /**
     * Briefe einer Portion erzeugen. d: vorlageId, betreff, text ({{brief.text}}), profilId, absender,
     * paare [{personId, empfaenger, email?}].
     *
     * @return array{ergebnisse: list<array{personId: string, dokumentId: string, pdfId: ?string, emailId: ?string}>,
     *     fehler: list<array{personId: string, empfaenger: string, fehler: string}>}
     */
    public function briefe(stdClass $d, bool $alsPdf = true): array
    {
        $ergebnisse = [];
        $fehler = [];
        $betreff = trim((string) ($d->betreff ?? ''));

        foreach ((array) ($d->paare ?? []) as $paar) {
            $paar = (object) $paar;

            try {
                $doc = $this->briefe->briefErstellen((object) [
                    'betreuterId' => (string) $paar->personId,
                    'vorlageId' => (string) ($d->vorlageId ?? ''),
                    'absender' => (string) ($d->absender ?? '') ?: 'User:' . $this->user->getId(),
                    'empfaenger' => (string) $paar->empfaenger,
                    'betreff' => $betreff,
                    'text' => (string) ($d->text ?? ''),
                    'profilId' => $d->profilId ?? null,
                ]);
                $docx = $this->entityManager->getEntityById('Attachment', (string) $doc->get('fileId'));
                $datei = $alsPdf ? $this->anhang(pathinfo((string) $docx->get('name'), PATHINFO_FILENAME) . '.pdf', 'application/pdf',
                    $this->onlyoffice->zuPdf($docx)) : $this->anhang((string) $docx->get('name'), (string) $docx->get('type'),
                    $this->entityManager->getRDBRepository('Attachment')->getContents($docx));
                $email = !empty($paar->email) ? $this->entwurf((string) $paar->personId, (string) $paar->email, $betreff ?: (string) $doc->get('name'), $datei) : null;
                $ergebnisse[] = ['personId' => (string) $paar->personId, 'dokumentId' => $doc->getId(),
                    'pdfId' => $email ? null : ($alsPdf ? $datei->getId() : null), 'emailId' => $email?->getId()];
                !$email && !$alsPdf && $this->entityManager->removeEntity($datei);
            } catch (Throwable $e) {
                $fehler[] = ['personId' => (string) $paar->personId, 'empfaenger' => (string) $paar->empfaenger, 'fehler' => $e->getMessage()];
            }
        }

        return ['ergebnisse' => $ergebnisse, 'fehler' => $fehler];
    }

    /**
     * Sammel-PDF aus den Einzel-PDFs (in Reihenfolge) als internes Dokument; die Einzel-PDFs werden danach entfernt.
     *
     * @return array{dokumentId: string, fileId: string}
     */
    public function sammeln(stdClass $d): array
    {
        $teile = [];

        foreach ((array) ($d->pdfIds ?? []) as $id) {
            $att = $this->entityManager->getEntityById('Attachment', (string) $id);
            ($att && $att->get('createdById') === $this->user->getId()) || ($att && $this->user->isAdmin()) || throw new Forbidden();
            $teile[] = $att;
        }

        if (!$teile) {
            throw new BadRequest('Keine Briefe für das Sammel-PDF.');
        }

        $name = mb_substr('Serienbrief „' . trim((string) ($d->name ?? 'Brief')) . '“ – ' . date('d.m.Y') . ' (Sammel-PDF, ' . count($teile) . ' Briefe)', 0, 200);
        $att = $this->entityManager->createEntity('Attachment', [
            'name' => preg_replace('/[\/\\\\:*?"<>|„“]+/u', '-', $name) . '.pdf', 'type' => 'application/pdf', 'role' => 'Attachment',
            'relatedType' => 'Document', 'field' => 'file',
            'contents' => $this->pdf->zusammenfuegen(array_map(fn ($a) => $this->entityManager->getRDBRepository('Attachment')->getContents($a), $teile)),
        ]);
        $doc = $this->entityManager->createEntity('Document', ['name' => $name, 'fileId' => $att->getId(), 'status' => 'Active',
            'richtung' => 'Intern', 'dokumentDatum' => date('Y-m-d'), 'assignedUserId' => $this->user->getId()]);
        $att->set('relatedId', $doc->getId());
        $this->entityManager->saveEntity($att);

        foreach ($teile as $teil) {
            $this->entityManager->removeEntity($teil);
        }

        return ['dokumentId' => $doc->getId(), 'fileId' => $att->getId()];
    }

    /**
     * E-Mail-Entwürfe des Serienbriefs senden (über das Postfach der angemeldeten Person).
     *
     * @param list<string> $ids
     * @return array{gesendet: int, fehler: list<string>}
     */
    public function senden(array $ids): array
    {
        $gesendet = 0;
        $fehler = [];

        foreach ($ids as $id) {
            $email = $this->entityManager->getEntityById('Email', (string) $id);

            if (!$email instanceof Email || $email->getStatus() !== Email::STATUS_DRAFT || !$this->acl->checkEntityEdit($email)) {
                $fehler[] = "E-Mail $id ist kein eigener Entwurf.";

                continue;
            }

            try {
                $this->sendService->send($email, $this->user);
                $gesendet++;
            } catch (Throwable $e) {
                $fehler[] = $email->get('to') . ': ' . $e->getMessage();
            }
        }

        return ['gesendet' => $gesendet, 'fehler' => $fehler];
    }

    /** @return iterable<Entity> */
    private function personen(stdClass $d): iterable
    {
        $repo = $this->entityManager->getRDBRepository('Betreuter');
        $offen = ['status!=' => [...Betreuungsende::STATUS, 'Archiviert']];
        $wo = match ((string) ($d->auswahl ?? 'aktiv')) {
            'liste' => ['id' => array_values(array_map('strval', (array) ($d->personIds ?? [])))],
            'meine' => $offen + ['assignedUserId' => $this->user->getId()],
            default => $offen,
        };

        return array_filter(iterator_to_array($repo->where($wo)->order('name')->find()), fn ($p) => $this->acl->checkEntityRead($p));
    }

    /** @return array{personId: string, personName: string, empfaenger: string, empfaengerName: string, anschrift: bool, email: ?string} */
    private function paar(Entity $p, Entity $e): array
    {
        $strasse = $e->getEntityType() === 'Account' ? 'billingAddressStreet' : 'addressStreet';

        return ['personId' => $p->getId(), 'personName' => (string) $p->get('name'), 'empfaenger' => $e->getEntityType() . ':' . $e->getId(),
            'empfaengerName' => (string) $e->get('name'), 'anschrift' => trim((string) $e->get($strasse)) !== '',
            'email' => $e->get('emailAddress') ?: null];
    }

    private function anhang(string $name, string $typ, string $inhalt): Entity
    {
        return $this->entityManager->createEntity('Attachment', ['name' => $name, 'type' => $typ, 'role' => 'Attachment',
            'parentType' => 'Email', 'field' => 'attachments', 'contents' => $inhalt]);
    }

    private function entwurf(string $personId, string $an, string $betreff, Entity $datei): Entity
    {
        $person = $this->entityManager->getEntityById('Betreuter', $personId);
        $email = $this->entityManager->createEntity('Email', [
            'status' => Email::STATUS_DRAFT,
            'to' => $an,
            'name' => mb_substr($betreff . ' – ' . $this->zuordnung->versand($personId)['betreff'], 0, 250),
            'isHtml' => false,
            'body' => "Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Schreiben „" . $betreff . '“ in der Betreuung von '
                . $person?->get('name') . ".\n\nMit freundlichen Grüßen\n" . $this->user->get('name'),
            'parentType' => 'Betreuter',
            'parentId' => $personId,
            'assignedUserId' => $this->user->getId(),
            'attachmentsIds' => [$datei->getId()],
        ]);

        return $email;
    }
}
