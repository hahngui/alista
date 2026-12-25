<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;

/**
 * Testes contra MariaDB real. Usa o banco de testes da configuração (testing.db, padrão
 * alista_test) e o recria do zero uma vez por execução. Sem conexão, os testes são pulados.
 * NUNCA aponte testing.db para o banco de produção: ele é apagado.
 */
abstract class DatabaseTestCase extends TestCase
{
    private static ?Database $db = null;
    private static ?string $unavailable = null;

    protected Database $database;

    public function setUp(): void
    {
        $this->database = self::database();
        $this->truncateData();
    }

    public static function testConfig(): Config
    {
        /** @var Config $base */
        $base = $GLOBALS['ALISTA_CONFIG'];
        $name = (string) $base->get('testing.db', 'alista_test');
        if (!str_ends_with($name, '_test')) {
            throw new \RuntimeException('testing.db precisa terminar em _test, por segurança.');
        }
        return $base->with(['db' => ['database' => $name], 'app' => ['env' => 'test', 'debug' => false, 'url' => 'https://alista.test'], 'mail' => ['driver' => 'memory']]);
    }

    public static function database(): Database
    {
        if (self::$unavailable !== null) {
            throw new Skipped(self::$unavailable);
        }
        if (self::$db === null) {
            $db = Database::fromConfig(self::testConfig());
            try {
                $db->pdo();
            } catch (\PDOException $e) {
                self::$unavailable = 'MariaDB de testes indisponível: ' . $e->getMessage();
                throw new Skipped(self::$unavailable);
            }
            self::resetSchema($db);
            self::$db = $db;
        }
        return self::$db;
    }

    public static function resetSchema(Database $db): void
    {
        $pdo = $db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->all('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') as $r) {
            $pdo->exec('DROP TABLE `' . str_replace('`', '', $r['t']) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        (new Migrator($db, ALISTA_ROOT . '/database/migrations'))->migrate();
    }

    /** Limpa dados entre testes, preservando schema_migrations. */
    private function truncateData(): void
    {
        $pdo = $this->database->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->database->all("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME <> 'schema_migrations'") as $r) {
            $pdo->exec('TRUNCATE TABLE `' . str_replace('`', '', $r['t']) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /* ---------- fábricas de dados de teste ---------- */

    protected function makeAccount(string $name): int
    {
        $id = $this->database->insert('INSERT INTO accounts (email, display_name, email_verified_at) VALUES (?, ?, UTC_TIMESTAMP(6))', [strtolower($name) . '@exemplo.test', $name]);
        $this->database->run("INSERT INTO profiles (kind, account_id, display_name) VALUES ('personal', ?, ?)", [$id, $name]);
        return $id;
    }

    protected function personalProfile(int $accountId): int
    {
        return (int) $this->database->scalar("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ?", [$accountId]);
    }

    /** @param list<int> $approved */
    protected function makeGroup(int $ownerId, array $approved = []): int
    {
        $g = $this->database->insert('INSERT INTO family_groups (name, created_by) VALUES (?, ?)', ['Família Teste', $ownerId]);
        $this->database->run("INSERT INTO memberships (group_id, account_id, role, status) VALUES (?, ?, 'owner', 'approved')", [$g, $ownerId]);
        foreach ($approved as $a) {
            $this->database->run("INSERT INTO memberships (group_id, account_id, role, status) VALUES (?, ?, 'member', 'approved')", [$g, $a]);
        }
        return $g;
    }

    protected function shareWish(int $wishId, int $groupId, int $by): void
    {
        $this->database->run('INSERT INTO wish_shares (wish_id, group_id, shared_by) VALUES (?, ?, ?)', [$wishId, $groupId, $by]);
    }

    protected function reserveUnit(int $unitId, int $authorId, string $status = 'reserved'): int
    {
        return $this->database->insert('INSERT INTO reservations (wish_unit_id, author_account_id, status) VALUES (?, ?, ?)', [$unitId, $authorId, $status]);
    }

    /** @return list<int> */
    protected function unitsOf(int $wishId): array
    {
        return array_map('intval', array_column($this->database->all('SELECT id FROM wish_units WHERE wish_id = ? ORDER BY seq', [$wishId]), 'id'));
    }
}
