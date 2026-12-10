<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\Migrator;
use Tests\DatabaseTestCase;

final class MigrationsTest extends DatabaseTestCase
{
    public function testSchemaIsAtCodeVersionAndRerunIsNoop(): void
    {
        $m = new Migrator($this->database, ALISTA_ROOT . '/database/migrations');
        $this->assertTrue($m->latestVersion() >= 5);
        $this->assertTrue($m->isCompatible());
        $this->assertSame([], $m->migrate());
    }

    public function testResumesFromFailedStep(): void
    {
        $dir = sys_get_temp_dir() . '/alista-mig-' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            foreach (glob(ALISTA_ROOT . '/database/migrations/*.php') as $f) {
                copy($f, $dir . '/' . basename($f));
            }
            // Passo 2 falha na primeira vez (tabela inexistente), passo 1 já terá sido aplicado.
            file_put_contents($dir . '/0999_tmp_resume.php', '<?php return ["CREATE TABLE tmp_resume_a (id INT)", "INSERT INTO tmp_resume_missing VALUES (1)", "DROP TABLE tmp_resume_a"];');
            $m = new Migrator($this->database, $dir);
            $this->assertThrows(\RuntimeException::class, fn () => $m->migrate());
            $this->assertSame(1, (int) $this->database->scalar('SELECT steps_done FROM schema_migrations WHERE version = 999'));
            $this->assertFalse($m->isCompatible());

            $this->database->pdo()->exec('CREATE TABLE tmp_resume_missing (id INT)');
            $this->assertSame([999], $m->migrate());
            $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tmp_resume_a'"));

            // Arquivo aplicado não pode mudar.
            file_put_contents($dir . '/0999_tmp_resume.php', '<?php return ["SELECT 1"];');
            $this->assertThrows(\RuntimeException::class, fn () => $m->migrate());
        } finally {
            $this->database->pdo()->exec('DROP TABLE IF EXISTS tmp_resume_missing');
            $this->database->pdo()->exec('DROP TABLE IF EXISTS tmp_resume_a');
            $this->database->run('DELETE FROM schema_migrations WHERE version = 999');
            array_map('unlink', glob($dir . '/*.php'));
            rmdir($dir);
        }
    }
}
