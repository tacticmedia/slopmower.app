<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Connection;

final class ConnectionPingSql
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function ping(): void
    {
        $this->connection->executeQuery($this->connection->getDatabasePlatform()->getDummySelectSQL());
    }
}
