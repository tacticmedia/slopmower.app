<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A worker keeps the connection between requests, and DBAL closes a lost connection only after a query fails (D150).
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: self::PRIORITY)]
final class PingConnectionListener
{
    /** After the idle connection listener at 192, before the session at 128 and the firewall at 8. */
    private const int PRIORITY = 160;

    public function __construct(
        private readonly Connection $connection,
        private readonly ConnectionPingSql $connectionPingSql,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->connection->isConnected()) {
            return;
        }

        try {
            $this->connectionPingSql->ping();
        } catch (DBALException) {
            $this->connection->close();
        }
    }
}
