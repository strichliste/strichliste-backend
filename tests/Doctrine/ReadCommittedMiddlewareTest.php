<?php

namespace App\Tests\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ReadCommittedMiddlewareTest extends KernelTestCase
{
    public function testMySqlConnectionsUseReadCommitted(): void
    {
        $connection = static::getContainer()->get(Connection::class);
        if (!$connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            self::markTestSkipped('MySQL/MariaDB only.');
        }

        self::assertSame('READ-COMMITTED', $connection->fetchOne('SELECT @@session.transaction_isolation'));
    }
}
