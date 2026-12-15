<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Adressbuch;

use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Wer mit einer betreuten Person zu tun hat, steht an ihr: unter „Institutionen“ die Organisationen (für
 * Einheiten und Ansprechpartner deren Organisation), unter „Personen“ nur Privatpersonen. Einheiten und
 * Ansprechpartner erscheinen in der Maske der Institution. Quellen: Absender, Empfänger und Ansprechpartner der
 * Dokumente, Institution und Kontakte der Vorgänge – auch das Gericht, als Institution des Vorgangs
 * „Rechtliche Betreuung“.
 *
 * Vorgänge tragen dieselbe Regel: als Institution die Organisation, als Kontakte nur Privatpersonen.
 */
class PersonVerknuepfung
{
    public function __construct(
        private EntityManager $entityManager,
        private Organisation $organisation,
    ) {}

    public function fuerDokument(Entity $doc): void
    {
        $beteiligte = [];

        foreach (['absender', 'empfaenger'] as $feld) {
            $beteiligte[] = [(string) $doc->get($feld . 'Type'), (string) $doc->get($feld . 'Id')];
        }

        $beteiligte[] = ['Contact', (string) $doc->get('ansprechpartnerId')];

        // beim Speichern stehen die Personen schon im Feld, auch wenn die Beziehung noch nicht geschrieben ist
        $personIds = $doc->has('betreuteIds') ? (array) $doc->get('betreuteIds')
            : array_map(fn ($p) => $p->getId(), iterator_to_array(
                $this->entityManager->getRDBRepository('Document')->getRelation($doc, 'betreute')->find()));

        foreach ($personIds as $personId) {
            $person = $this->entityManager->getEntityById('Betreuter', $personId);

            foreach ($person ? $beteiligte : [] as [$typ, $id]) {
                $this->verknuepfe($person, $typ, $id);
            }
        }
    }

    public function fuerVorgang(Entity $case): void
    {
        $person = $case->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $case->get('betreuterId')) : null;

        if (!$person) {
            return;
        }

        $this->verknuepfe($person, 'Account', (string) $case->get('accountId'));

        foreach ($case->getLinkMultipleIdList('contacts') as $id) {
            $this->verknuepfe($person, 'Contact', $id);
        }
    }

    /**
     * Vorgang auf die Regel bringen (vor dem Speichern): Einheit → Organisation, Ansprechpartner raus.
     */
    public function vorgangBereinigen(Entity $case): void
    {
        $account = $case->get('accountId') ? $this->entityManager->getEntityById('Account', $case->get('accountId')) : null;

        if ($account && $account->get('uebergeordnetId')) {
            $org = $this->organisation->wurzel($account);
            $case->set(['accountId' => $org->getId(), 'accountName' => $org->get('name')]);
        }

        if ($case->isNew() || $case->isAttributeChanged('contactsIds')) {
            $ids = $case->getLinkMultipleIdList('contacts');
            $privat = array_values(array_filter($ids, function (string $id) {
                $k = $this->entityManager->getEntityById('Contact', $id);

                return $k && !$this->organisation->istAnsprechpartner($k);
            }));

            if ($privat !== $ids) {
                $case->set('contactsIds', $privat);
            }
        }
    }

    /**
     * Bestand umstellen und nachtragen (Installation/Update).
     */
    public function alle(): void
    {
        $repo = $this->entityManager->getRDBRepository('Betreuter');

        foreach ($repo->find() as $person) {
            // Einheiten → Organisation, Ansprechpartner → Organisation ihrer Institution
            foreach ($repo->getRelation($person, 'institutionen')->find() as $account) {
                if ($account->get('uebergeordnetId')) {
                    $repo->getRelation($person, 'institutionen')->unrelate($account);
                    $this->verknuepfe($person, 'Account', $account->getId());
                }
            }

            foreach ($repo->getRelation($person, 'kontakte')->find() as $kontakt) {
                if ($this->organisation->istAnsprechpartner($kontakt)) {
                    $repo->getRelation($person, 'kontakte')->unrelate($kontakt);
                    $this->verknuepfe($person, 'Contact', $kontakt->getId());
                }
            }
        }

        $caseRepo = $this->entityManager->getRDBRepository('Case');

        foreach ($caseRepo->find() as $case) {
            // Institution: Einheit → Organisation
            $vorher = $case->get('accountId');
            $this->vorgangBereinigen($case);

            if ($case->get('accountId') !== $vorher) {
                $this->entityManager->saveEntity($case, ['skipHooks' => true, 'silent' => true]);
            }

            // Kontakte: Ansprechpartner lösen (stehen in der Institution)
            foreach ($caseRepo->getRelation($case, 'contacts')->find() as $kontakt) {
                if ($this->organisation->istAnsprechpartner($kontakt)) {
                    $caseRepo->getRelation($case, 'contacts')->unrelate($kontakt);
                }
            }

            $case->loadLinkMultipleField('contacts');
            $this->fuerVorgang($case);
        }

        foreach ($this->entityManager->getRDBRepository('Document')->where(['absenderId!=' => null])->find() as $doc) {
            $this->fuerDokument($doc);
        }
    }

    private function verknuepfe(Entity $person, string $typ, string $id): void
    {
        if ($id === '' || !in_array($typ, ['Account', 'Contact'], true)) {
            return;
        }

        $eintrag = $this->entityManager->getEntityById($typ, $id);

        if (!$eintrag) {
            return;
        }

        $org = $this->organisation->organisationVon($eintrag);
        [$link, $ziel] = $org ? ['institutionen', $org] : ['kontakte', $eintrag];

        $beziehung = $this->entityManager->getRDBRepository('Betreuter')->getRelation($person, $link);

        if (!$beziehung->isRelated($ziel)) {
            $beziehung->relate($ziel);
        }
    }
}
