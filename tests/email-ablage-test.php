<?php
/*
 * Tests (Plan 35): E-Mail per Drag-and-Drop ablegen – eine .eml wird mit EspoCRMs Mail-Import eingelesen (Absender,
 * Datum, Betreff, Anhänge) und der Akte (Person, Vorgang) zugeordnet; dieselbe Mail ein zweites Mal ergibt kein
 * Duplikat; .msg und andere Dateien werden mit Hinweis abgelehnt. Gegen EspoCRM, alles wird zurückgerollt.
 * Aufruf: php tests/email-ablage-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\BadRequest;
use Espo\Modules\Betreuung\Tools\Email\Ablage;
use Symfony\Component\Mime\Email as Mime;

$t = EspoTest::start();
$em = $t->em();

$p = $t->person(['lastName' => 'Mailablage']);
$v = $em->createEntity('Case', ['name' => 'Wohngeld (Test)', 'status' => 'Offen', 'betreuterId' => $p->getId()]);
$mail = (new Mime())->from('sachbearbeitung@wohngeldstelle-test.de')->to('betreuung@example.org')
    ->subject('Wohngeldbescheid ' . uniqid())->date(new DateTimeImmutable('2026-11-20 09:15:00', new DateTimeZone('Europe/Berlin')))
    ->text('Anbei der Bescheid.')->attach('%PDF-1.4 Bescheid', 'Bescheid.pdf', 'application/pdf');
$mail->getHeaders()->addIdHeader('Message-ID', uniqid('ablage') . '@wohngeldstelle-test.de');
$eml = $mail->toString();

$a = $t->create(Ablage::class);
$r = $a->ablegen('Wohngeldbescheid.eml', $eml, $p->getId(), $v->getId());
$e = $em->getEntityById('Email', $r['emailId']);
check('eingelesen: Absender, Betreff, Datum, Status', [$e->get('from') ?? $e->getFromAddress(), str_starts_with((string) $e->get('name'), 'Wohngeldbescheid'),
    substr((string) $e->get('dateSent'), 0, 16), $e->getStatus(), $r['neu']],
    ['sachbearbeitung@wohngeldstelle-test.de', true, '2026-11-20 08:15', 'Archived', true]);
check('der Akte zugeordnet: Person und Vorgang', [$e->get('betreuterId'), $e->get('vorgangId')], [$p->getId(), $v->getId()]);
check('Anhang übernommen', $em->getRDBRepository('Attachment')->where(['parentType' => 'Email', 'parentId' => $e->getId(), 'role' => 'Attachment'])
    ->count(), 1);

$r2 = $a->ablegen('nochmal.eml', $eml, $p->getId(), null);
check('dieselbe Mail nochmal: kein Duplikat', [$r2['emailId'], $r2['neu']], [$r['emailId'], false]);

$fehler = function (string $name, string $inhalt) use ($a, $p) {
    try {
        $a->ablegen($name, $inhalt, $p->getId(), null);

        return 'angenommen';
    } catch (BadRequest $x) {
        return $x->getMessage();
    }
};
check('.msg aus Outlook für Windows: abgelehnt mit Hinweis', str_contains($fehler('Brief.msg', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 100)), 'Outlook'), true);
check('keine E-Mail: abgelehnt', str_contains($fehler('Foto.eml', 'nur Text ohne Kopfzeilen'), 'keine E-Mail'), true);

$t->ende();
fertig();
