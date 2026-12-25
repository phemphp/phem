<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace App;

/**
 * The SQLite file of the e2e pages: the requests of all the browsers share it. It is
 * in var/, which is new in each run of `make test-e2e`, so each store creates its table when it
 * first connects. Without the Docker image, the entries of the last run stay: give each test its
 * own room.
 */
final class Database
{
    private ?\PDO $pdo = null;
    /** @var array<string, true> the tables that this connection created */
    private array $tables = [];

    public function __construct(private readonly string $path)
    {
    }

    /** The connection, with the table of a store (`CREATE TABLE IF NOT EXISTS ...`). */
    public function connect(string $table): \PDO
    {
        $pdo = $this->connection();

        if (!isset($this->tables[$table])) {
            $pdo->exec($table);
            $this->tables[$table] = true;
        }

        return $pdo;
    }

    /** The connection, with no table: for a transaction around the stores. */
    public function connection(): \PDO
    {
        return $this->pdo ??= $this->open();
    }

    private function open(): \PDO
    {
        if (!is_dir(\dirname($this->path))) {
            mkdir(\dirname($this->path), 0o777, true);
        }

        return new \PDO('sqlite:'.$this->path, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    }
}
