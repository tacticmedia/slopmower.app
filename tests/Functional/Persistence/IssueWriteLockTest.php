<?php

declare(strict_types=1);

namespace App\Tests\Functional\Persistence;

use App\Application\IssueCommands;
use App\Domain\Actor\Actor;
use App\Domain\Identity\TenantId;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueCategory;
use App\Domain\Issue\IssueKey;
use App\Domain\Issue\IssueLinkKind;
use App\Domain\Issue\IssueStatus;
use App\Entity\Issue;
use App\Entity\User;
use App\Tenancy\TenantContext;
use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Fixtures\TenantFixtures;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A second session holds FOR KEY SHARE, which conflicts only with the FOR UPDATE of a write. The flush of a write
 * (counter and issue updates, foreign-key checks) does not wait for it, so a case fails only when its write loses its
 * explicit lock.
 */
final class IssueWriteLockTest extends KernelTestCase
{
    use ApiFixtures;
    use ResetDatabase;

    /** SQLSTATE lock_not_available. */
    private const string LOCK_TIMEOUT = '55P03';

    private const string AGENT = 'claude-code laptop';

    private const string SESSION = 'billing-3f9a';

    /**
     * @param \Closure(IssueCommands, User): Issue $write
     */
    #[TestDox('A new issue, a comment, a section change, a move, an agent write, and a link wait for the row lock of another session')]
    #[DataProvider('lockedWrites')]
    public function testWriteWaitsForTheRowLock(?int $lockedIssueNumber, \Closure $write): void
    {
        $user = TenantFixtures::of(self::getContainer())->create();
        self::getContainer()->get(TenantContext::class)->set($user->getTenantId());
        self::storeProject($user->getTenantId(), 'SM');
        $commands = self::getContainer()->get(IssueCommands::class);
        $commands->create('SM', 'Round invoice totals once', IssueCategory::Change, null, null, IssueStatus::Draft, Actor::user($user->getId()));
        $commands->create('SM', 'Describe the rounding', IssueCategory::Change, null, null, IssueStatus::Draft, Actor::user($user->getId()));
        $holder = self::holdRowLock($user->getTenantId(), $lockedIssueNumber);
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement("SET lock_timeout = '200ms'");

        try {
            $write($commands, $user);
            self::fail('The write did not wait for the row lock.');
        } catch (DriverException $timeout) {
            self::assertSame(self::LOCK_TIMEOUT, $timeout->getSQLState());
        } finally {
            $connection->executeStatement('RESET lock_timeout');
            $holder->rollBack();
            $holder->close();
        }
    }

    /**
     * @return iterable<string, array{?int, \Closure(IssueCommands, User): Issue}>
     */
    public static function lockedWrites(): iterable
    {
        [$first, $second] = [new IssueKey('SM', 1), new IssueKey('SM', 2)];

        yield 'creation, project row' => [null, static fn (IssueCommands $commands, User $user): Issue => $commands->create('SM', 'Round each line', IssueCategory::Change, null, null, IssueStatus::Draft, Actor::user($user->getId()))];
        yield 'comment, project row' => [null, static fn (IssueCommands $commands, User $user): Issue => $commands->comment($first, 'The test is next.', CommentLabel::Comment, Actor::agent($user->getId(), self::AGENT), self::SESSION)->getIssue()];
        yield 'section change, project row' => [null, static fn (IssueCommands $commands, User $user): Issue => $commands->update($first, null, null, null, null, null, null, 'Rounds in TaxRounding.', Actor::user($user->getId()), null)];
        yield 'move, project row' => [null, static fn (IssueCommands $commands): Issue => $commands->rank($second, $first, after: false)];
        yield 'claim, issue row' => [1, static fn (IssueCommands $commands, User $user): Issue => $commands->update($first, null, null, null, null, null, null, 'Rounds in TaxRounding.', Actor::agent($user->getId(), self::AGENT), self::SESSION)];
        yield 'link, row of the lower key' => [1, static fn (IssueCommands $commands, User $user): Issue => $commands->link($second, $first, IssueLinkKind::Relates, 'SM-1 rounds first.', Actor::user($user->getId()))];
        yield 'link, row of the higher key' => [2, static fn (IssueCommands $commands, User $user): Issue => $commands->link($second, $first, IssueLinkKind::Relates, 'SM-1 rounds first.', Actor::user($user->getId()))];
    }

    /**
     * @param int|null $issueNumber Null locks the project row
     *
     * @return Connection With the transaction that holds the lock open
     */
    private static function holdRowLock(TenantId $tenantId, ?int $issueNumber): Connection
    {
        $holder = DriverManager::getConnection(self::getContainer()->get(Connection::class)->getParams());
        $holder->beginTransaction();
        $locked = null === $issueNumber
            ? $holder->fetchOne("SELECT id FROM project WHERE tenant_id = ? AND key = 'SM' FOR KEY SHARE", [$tenantId->toRfc4122()])
            : $holder->fetchOne("SELECT issue.id FROM issue JOIN project ON project.id = issue.project_id WHERE project.tenant_id = ? AND project.key = 'SM' AND issue.number = ? FOR KEY SHARE OF issue", [$tenantId->toRfc4122(), $issueNumber]);
        self::assertNotFalse($locked);

        return $holder;
    }
}
