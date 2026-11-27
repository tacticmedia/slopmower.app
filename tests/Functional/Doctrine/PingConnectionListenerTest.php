<?php

declare(strict_types=1);

namespace App\Tests\Functional\Doctrine;

use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Fixtures\TenantFixtures;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PingConnectionListenerTest extends WebTestCase
{
    use ApiFixtures;
    use ResetDatabase;

    #[TestDox('A request after the database ended the connection of the kernel passes')]
    public function testRequestAfterTerminatedConnectionPasses(): void
    {
        $client = static::createClient();
        // A reboot closes the connection, as DoctrineBundle::shutdown() does. A worker keeps it.
        $client->disableReboot();
        [, $secret] = self::storeToken(TenantFixtures::of(self::getContainer())->create());
        self::assertSame(200, self::bearerRequest($client, $secret, 'GET', '/api/v1/me')->getStatusCode());

        $connection = self::getContainer()->get(Connection::class);
        $backendPid = $connection->fetchOne('SELECT pg_backend_pid()');
        DriverManager::getConnection($connection->getParams())->executeQuery('SELECT pg_terminate_backend(?)', [$backendPid]);

        self::assertSame(200, self::bearerRequest($client, $secret, 'GET', '/api/v1/me')->getStatusCode());
    }
}
