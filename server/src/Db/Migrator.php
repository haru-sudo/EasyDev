<?php

declare(strict_types=1);

namespace EasyDev\Db;

final class Migrator
{
    public function __construct(private Database $db) {}

    /** @return list<string> applied migration names */
    public function migrate(): array
    {
        $this->db->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(191) PRIMARY KEY, applied_at INTEGER NOT NULL)');
        $done = array_column($this->db->all('SELECT version FROM schema_migrations'), 'version');
        $applied = [];
        foreach (Schema::migrations() as $version => $statements) {
            if (in_array($version, $done, true)) {
                continue;
            }
            foreach ($statements as $sql) {
                $this->db->pdo->exec($this->translate($sql));
            }
            $this->db->insert('schema_migrations', ['version' => $version, 'applied_at' => time()]);
            $applied[] = $version;
        }
        return $applied;
    }

    private function translate(string $sql): string
    {
        $mysql = $this->db->driver === 'mysql';
        $map = [
            '{ID}' => $mysql ? 'BIGINT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT',
            '{STR}' => 'VARCHAR(191)',
            '{PATH}' => 'VARCHAR(700)',
            '{TEXT}' => 'TEXT',
            '{LONGTEXT}' => $mysql ? 'LONGTEXT' : 'TEXT',
            '{BLOB}' => $mysql ? 'LONGBLOB' : 'BLOB',
            '{INT}' => $mysql ? 'BIGINT' : 'INTEGER',
            '{ENGINE}' => $mysql ? 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '',
        ];
        return strtr($sql, $map);
    }
}
