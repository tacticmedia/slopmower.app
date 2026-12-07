<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Contract\JsonApiAssertions;
use App\Tests\Support\Contract\SchemaValidator;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Fixtures\TenantFixtures;
use App\Tests\Support\Mcp\McpAssertions;
use App\Tests\Support\Mcp\McpTestClient;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * D170: an actor and an issue party of a tool result have only their kind and their name.
 */
final class ToolActorTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const string AGENT_NAME = 'claude-code laptop';

    #[TestDox('A tool result gives each actor and issue party as kind and name, and REST keeps the user ID and the avatar URL')]
    public function testToolAndRestShapes(): void
    {
        $client = static::createClient();
        $user = TenantFixtures::of(self::getContainer())->create();
        $mcp = new McpTestClient($client, self::storeToken($user, name: self::AGENT_NAME)[1]);
        self::storeProject($user->getTenantId(), 'SM');
        self::assertToolResult($mcp, $mcp->callTool('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change']), 'create_issue');
        self::assertToolResult($mcp, $mcp->callTool('comment_on_issue', ['issue' => 'SM-1', 'session' => 'billing-3f9a', 'body' => 'Round once per invoice.']), 'comment_on_issue');
        $client->loginUser($user, 'web');
        self::assertApiResponse(self::apiRequest($client, 'POST', '/api/v1/issues/SM-1/comments', ['body' => 'Keep `round()` as deprecated.']), 201, 'issue.schema.json#/$defs/IssueWriteResult');

        $tool = self::assertToolResult($mcp, $mcp->callTool('get_issue', ['issue' => 'SM-1', 'fields' => ['thread']]), 'get_issue');
        $rest = self::assertApiResponse(self::apiRequest($client, 'GET', '/api/v1/issues/SM-1'), 200, 'issue.schema.json#/$defs/IssueDetail');

        self::assertSame([['kind' => 'agent', 'name' => self::AGENT_NAME], ['kind' => 'user', 'name' => $user->getLogin()]], array_column($tool['thread'], 'actor'));
        self::assertSame([['kind' => 'user', 'name' => $user->getLogin()], ['kind' => 'agent']], [$tool['issue']['requester'], $tool['issue']['assignee']]);
        self::assertSame([], SchemaValidator::errors((string) json_encode($tool['thread'][1]['actor']), 'actor.schema.json#/$defs/ToolActor'));
        self::assertSame([], SchemaValidator::errors((string) json_encode($tool['issue']['requester']), 'issue.schema.json#/$defs/ToolIssueParty'));
        self::assertSame([$user->getId()->toString(), $user->getAvatarUrl()], [$rest['thread'][1]['actor']['userId'], $rest['thread'][1]['actor']['avatarUrl']]);
        self::assertSame($user->getId()->toString(), $rest['issue']['requester']['userId']);
    }
}
