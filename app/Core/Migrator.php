<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Migrações numeradas e retomáveis (PRD 18.4).
 *
 * Cada arquivo database/migrations/NNNN_nome.php devolve uma lista de comandos SQL.
 * DDL no MariaDB faz commit implícito, então não há rollback de estrutura: o progresso
 * é gravado comando a comando em schema_migrations.steps_done. Se um passo falhar,
 * corrija a causa e rode de novo; a execução continua do passo que falhou.
 * Arquivo já aplicado não pode mudar (checksum); crie uma migração nova.
 */
final class Migrator
{
    public function __construct(private Database $db, private string $dir)
    {
    }

    /** @return array<int,array{version:int,name:string,file:string}> ordenado por versão */
    public function available(): array
    {
        $out = [];
        foreach (glob($this->dir . '/*.php') ?: [] as $file) {
            if (!preg_match('/^(\d{4})_([a-z0-9_]+)\.php$/', basename($file), $m)) {
                throw new RuntimeException('Nome de migração inválido: ' . basename($file));
            }
            $v = (int) $m[1];
            if (isset($out[$v])) {
                throw new RuntimeException("Duas migrações com o número $m[1].");
            }
            $out[$v] = ['version' => $v, 'name' => $m[2], 'file' => $file];
        }
        ksort($out);
        return $out;
    }

    public function latestVersion(): int
    {
        $all = $this->available();
        return $all === [] ? 0 : (int) array_key_last($all);
    }

    /** Maior versão concluída no banco; 0 se a tabela não existe. */
    public function currentVersion(): int
    {
        if (!$this->hasTable()) {
            return 0;
        }
        return (int) ($this->db->scalar('SELECT COALESCE(MAX(version), 0) FROM schema_migrations WHERE finished_at IS NOT NULL') ?? 0);
    }

    /** O código só serve requisições se o banco estiver exatamente na versão esperada. */
    public function isCompatible(): bool
    {
        return $this->currentVersion() === $this->latestVersion() && $this->pending() === [];
    }

    /** @return list<array{version:int,name:string,file:string}> */
    public function pending(): array
    {
        $done = [];
        if ($this->hasTable()) {
            foreach ($this->db->all('SELECT version FROM schema_migrations WHERE finished_at IS NOT NULL') as $r) {
                $done[(int) $r['version']] = true;
            }
        }
        return array_values(array_filter($this->available(), static fn ($m) => !isset($done[$m['version']])));
    }

    /**
     * Aplica tudo que falta. Devolve as versões concluídas nesta execução.
     * @param callable(string):void|null $log
     * @return list<int>
     */
    public function migrate(?callable $log = null): array
    {
        $log ??= static function (string $msg): void {};
        $this->ensureTable();
        $this->verifyChecksums();

        $applied = [];
        foreach ($this->pending() as $m) {
            $steps = $this->load($m['file']);
            $checksum = hash_file('sha256', $m['file']);
            $row = $this->db->one('SELECT steps_done, checksum FROM schema_migrations WHERE version = ?', [$m['version']]);
            if ($row === null) {
                $this->db->run(
                    'INSERT INTO schema_migrations (version, name, checksum, steps_total, steps_done, started_at) VALUES (?, ?, ?, ?, 0, UTC_TIMESTAMP(6))',
                    [$m['version'], $m['name'], $checksum, count($steps)],
                );
                $start = 0;
            } else {
                if ($row['checksum'] !== $checksum) {
                    // Arquivo mudou no meio de uma aplicação parcial: só seguimos se os passos já feitos são idênticos.
                    $log(sprintf('Aviso: %04d mudou desde a tentativa anterior; retomando do passo %d.', $m['version'], (int) $row['steps_done'] + 1));
                    $this->db->run('UPDATE schema_migrations SET checksum = ?, steps_total = ? WHERE version = ?', [$checksum, count($steps), $m['version']]);
                }
                $start = (int) $row['steps_done'];
            }

            for ($i = $start; $i < count($steps); $i++) {
                $log(sprintf('%04d_%s: passo %d/%d', $m['version'], $m['name'], $i + 1, count($steps)));
                try {
                    $this->db->pdo()->exec($steps[$i]);
                } catch (\PDOException $e) {
                    $this->db->run('UPDATE schema_migrations SET last_error = ? WHERE version = ?', [mb_substr($e->getMessage(), 0, 1000), $m['version']]);
                    throw new RuntimeException(sprintf('Migração %04d falhou no passo %d: %s', $m['version'], $i + 1, $e->getMessage()), 0, $e);
                }
                $this->db->run('UPDATE schema_migrations SET steps_done = ?, last_error = NULL WHERE version = ?', [$i + 1, $m['version']]);
            }
            $this->db->run('UPDATE schema_migrations SET finished_at = UTC_TIMESTAMP(6) WHERE version = ?', [$m['version']]);
            $applied[] = $m['version'];
        }
        return $applied;
    }

    /** @return list<string> */
    private function load(string $file): array
    {
        $steps = require $file;
        if (!is_array($steps) || !array_is_list($steps) || $steps === []) {
            throw new RuntimeException('Migração deve devolver uma lista de comandos SQL: ' . basename($file));
        }
        foreach ($steps as $s) {
            if (!is_string($s) || trim($s) === '') {
                throw new RuntimeException('Passo vazio ou inválido em ' . basename($file));
            }
        }
        return $steps;
    }

    private function verifyChecksums(): void
    {
        $avail = $this->available();
        foreach ($this->db->all('SELECT version, checksum FROM schema_migrations WHERE finished_at IS NOT NULL') as $r) {
            $v = (int) $r['version'];
            if (!isset($avail[$v])) {
                throw new RuntimeException(sprintf('O banco tem a migração %04d, que não existe no código. Código antigo sobre banco novo?', $v));
            }
            if (hash_file('sha256', $avail[$v]['file']) !== $r['checksum']) {
                throw new RuntimeException(sprintf('A migração %04d foi alterada depois de aplicada. Crie uma nova em vez de editar.', $v));
            }
        }
    }

    private function hasTable(): bool
    {
        return (bool) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['schema_migrations'],
        );
    }

    private function ensureTable(): void
    {
        $this->db->pdo()->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version     INT UNSIGNED NOT NULL PRIMARY KEY,
                name        VARCHAR(120) NOT NULL,
                checksum    CHAR(64) NOT NULL,
                steps_total SMALLINT UNSIGNED NOT NULL,
                steps_done  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                last_error  VARCHAR(1000) NULL,
                started_at  DATETIME(6) NOT NULL,
                finished_at DATETIME(6) NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }
}
