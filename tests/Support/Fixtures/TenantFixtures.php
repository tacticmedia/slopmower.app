<?php

declare(strict_types=1);

namespace App\Tests\Support\Fixtures;

use App\Entity\User;
use App\Factory\TenantFactory;
use App\Factory\UserFactory;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds a tenant with its one user.
 */
final class TenantFixtures
{
    private string $login = 'jan';
    private ?int $githubUserId = null;

    private function __construct(private readonly ObjectManager $objectManager)
    {
    }

    public static function of(ContainerInterface $container): self
    {
        return new self($container->get('doctrine')->getManager());
    }

    public function withLogin(string $login): self
    {
        $fixtures = clone $this;
        $fixtures->login = $login;

        return $fixtures;
    }

    public function withGitHubUser(int $githubUserId): self
    {
        $fixtures = clone $this;
        $fixtures->githubUserId = $githubUserId;

        return $fixtures;
    }

    /**
     * Clears the object manager afterwards, so later reads go through the SQL filter, not the identity map.
     */
    public function create(): User
    {
        $now = Clock::get()->now();
        $tenant = TenantFactory::createOne(['createdAt' => $now]);
        $users = null === $this->githubUserId ? UserFactory::new() : UserFactory::new()->gitHub($this->githubUserId);
        $user = $users->create(['tenantId' => $tenant->getId(), 'login' => $this->login, 'signedInAt' => $now]);

        $this->objectManager->clear();

        return $user;
    }
}
