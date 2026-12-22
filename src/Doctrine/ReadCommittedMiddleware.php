<?php

namespace App\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

/**
 * MySQL defaults to REPEATABLE READ, where a refresh after waiting for a lock still
 * returns the old balance. Runs on every connect, so a reconnect keeps the setting.
 */
final class ReadCommittedMiddleware implements Driver\Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Driver\Connection
            {
                $connection = parent::connect($params);
                if ($this->getDatabasePlatform($connection) instanceof AbstractMySQLPlatform) {
                    $connection->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
                }

                return $connection;
            }
        };
    }
}
