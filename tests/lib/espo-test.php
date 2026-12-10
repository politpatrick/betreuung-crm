<?php
/*
 * Testgerüst für Tests gegen die laufende EspoCRM-Instanz: alles geschieht in einer Datenbank-Transaktion, die am Ende
 * (auch bei Abbruch) zurückgerollt wird. paperless ist innerhalb der Transaktion abgeschaltet, damit Hooks keine
 * Tags oder Korrespondenten anlegen; verbrauchte Nummern (Aktennummer, Vorgangsnummer) werden danach zurückgesetzt.
 * Tabellensperren (LOCK TABLES, z. B. im Mail-Import von EspoCRM) würden die Transaktion in MySQL beenden und alles
 * festschreiben – darum ist die Sperre im Test wirkungslos, und paperless wird am Ende ausdrücklich wieder in den
 * vorherigen Zustand gesetzt, auch wenn das Zurückrollen scheitert.
 * Nur die Datenbank wird zurückgerollt – Dateien oder Aufrufe anderer Dienste nicht. Instanz: ESPO_DIR, Standard ~/Sites/espocrm.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use Espo\Core\Application;
use Espo\Core\InjectableFactory;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

$fail = 0;

function check(string $label, mixed $got, mixed $expected): void
{
    global $fail;
    $ok = $got == $expected && (is_array($expected) || gettype($got) === gettype($expected) || is_numeric($got));
    $fail += $ok ? 0 : 1;
    printf("%s %-58s %s%s\n", $ok ? '✓' : '✗', $label, json_encode($got, JSON_UNESCAPED_UNICODE),
        $ok ? '' : '  (erwartet ' . json_encode($expected, JSON_UNESCAPED_UNICODE) . ')');
}

function fertig(): void
{
    global $fail;
    echo $fail ? "\n$fail Fehler\n" : "\nAlle Tests bestanden.\n";
    exit($fail ? 1 : 0);
}

class EspoTest
{
    private bool $offen = true;
    private int $beginn;
    /** enabled der paperless-Integration vor dem Test (false: nicht vorhanden) */
    private string|int|false $paperlessVorher = false;

    private function __construct(private Application $app) {}

    public static function start(): self
    {
        $dir = getenv('ESPO_DIR') ?: getenv('HOME') . '/Sites/espocrm';
        chdir($dir);
        require_once $dir . '/bootstrap.php';

        $app = new Application();
        $app->setupSystemUser();

        // EspoCRM fängt Fehler ab und schreibt sie nur ins Log – im Test sichtbar machen
        set_exception_handler(function (Throwable $e) {
            fwrite(STDERR, '✗ Abbruch: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
            exit(1);
        });
        $t = new self($app);
        $t->beginn = time() - 1;

        $pdo = $t->em()->getPDO();
        $t->paperlessVorher = $pdo->query("SELECT enabled FROM integration WHERE id = 'Paperless'")->fetchColumn();
        // LOCK TABLES beendet in MySQL die Transaktion: im Test eine Sperre ohne Wirkung (es gibt keine gleichzeitigen Zugriffe)
        (new ReflectionProperty(Espo\ORM\EntityManager::class, 'locker'))->setValue($t->em(), new class implements Espo\ORM\Locker\Locker {
            private bool $gesperrt = false;
            public function isLocked(): bool { return $this->gesperrt; }
            public function lockExclusive(string $entityType): void { $this->gesperrt = true; }
            public function lockShare(string $entityType): void { $this->gesperrt = true; }
            public function commit(): void { $this->gesperrt = false; }
            public function rollback(): void { $this->gesperrt = false; }
        });
        // über EspoCRMs TransactionManager, damit eigene Transaktionen (z. B. Mehrfachauswahl speichern) zu Savepoints werden
        $t->em()->getTransactionManager()->start();
        $pdo->exec("UPDATE integration SET enabled = 0 WHERE id = 'Paperless'");
        register_shutdown_function(fn () => $t->ende());

        return $t;
    }

    public function em(): EntityManager
    {
        return $this->app->getContainer()->getByClass(EntityManager::class);
    }

    /**
     * @template T of object
     * @param class-string<T> $klasse
     * @return T
     */
    public function create(string $klasse): object
    {
        return $this->app->getContainer()->getByClass(InjectableFactory::class)->create($klasse);
    }

    /**
     * Betreute Person „Test …“, zuständig der erste aktive Administrator.
     *
     * @param array<string, mixed> $werte
     */
    public function person(array $werte = []): Entity
    {
        $admin = $this->em()->getRDBRepository('User')->where(['type' => 'admin', 'isActive' => true])->findOne();

        return $this->em()->createEntity('Betreuter', $werte + [
            'firstName' => 'Test',
            'lastName' => 'Person',
            'status' => 'Aktiv',
            'assignedUserId' => $admin?->getId(),
        ]);
    }

    public function ende(): void
    {
        if ($this->offen) {
            $this->offen = false;
            $pdo = $this->em()->getPDO();
            $tm = $this->em()->getTransactionManager();

            try {
                while ($tm->getLevel() > 0) {
                    $tm->rollback();
                }
            } finally {
                // paperless wie vorher, auch wenn die Transaktion schon beendet war (sonst bliebe die Anbindung aus)
                $this->paperlessVorher !== false && $pdo->prepare("UPDATE integration SET enabled = ? WHERE id = 'Paperless'")
                    ->execute([$this->paperlessVorher]);
            }

            // Ein Rollback gibt verbrauchte Zähler (Aktennummer, Vorgangsnummer) nicht zurück: auf höchste Nummer + 1
            $tabellen = $pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND EXTRA LIKE '%auto_increment%'")->fetchAll(PDO::FETCH_COLUMN);

            foreach ($tabellen as $tabelle) {
                $pdo->exec("ALTER TABLE `$tabelle` AUTO_INCREMENT = 1");
            }

            // Ein Rollback löscht keine Dateien: Anhänge aus dem Testlauf, zu denen es keinen Datensatz mehr gibt
            $vorhanden = array_flip($pdo->query('SELECT id FROM attachment')->fetchAll(PDO::FETCH_COLUMN));

            foreach (glob('data/upload/*') ?: [] as $datei) {
                if (is_file($datei) && filemtime($datei) >= $this->beginn && !isset($vorhanden[basename($datei)])) {
                    unlink($datei);
                }
            }
        }
    }
}
