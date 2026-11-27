<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\User;
use App\Security\CurrentActor;
use App\Tests\Support\Api\AgentApiFixtures;
use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Api\RequestApiFixtures;
use App\Tests\Support\Api\ReviewApiFixtures;
use App\Tests\Support\Contract\JsonApiAssertions;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Environment\EnvironmentVariables;
use App\Tests\Support\Filesystem\TemporaryDirectories;
use App\Tests\Support\Mcp\McpAssertions;
use App\Tests\Support\Mcp\McpTestClient;
use App\Tests\Support\Messenger\QueuedMessages;
use App\Tests\Support\Source\LocalSources;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Q24 and Q25 of docs/specs/rest-api-requests.md, decision D155.
 */
final class TypeAndGroupTest extends WebTestCase
{
    use AgentApiFixtures;
    use ApiFixtures;
    use EnvironmentVariables;
    use JsonApiAssertions;
    use LocalSources;
    use McpAssertions;
    use QueuedMessages;
    use RequestApiFixtures;
    use ResetDatabase;
    use ReviewApiFixtures;
    use TemporaryDirectories;

    private KernelBrowser $client;

    private User $user;

    private string $reviewId;

    protected function setUp(): void
    {
        $this->useTemporaryLocalSources();
        $this->newSource()->commit(self::codeFiles());
        $this->client = static::createClient();
        $this->user = self::signIn($this->client);
        $this->reviewId = self::startCodeReview($this->client);
    }

    #[TestDox('A change to question writes request.retyped, and request.plan_waived on a request that asks for a plan')]
    public function testChangeToQuestionWaivesThePlan(): void
    {
        $requestId = $this->openedRequest(['requireApproval' => true]);

        $result = self::requestCommand($this->client, $requestId, 'type', ['type' => 'question']);

        self::assertSame(['question', false, 'agent'], [$result['request']['type'], $result['request']['requireApproval'], $result['request']['awaiting']]);
        self::assertSame([['request.retyped', 'question'], ['request.plan_waived', null]], array_map(static fn (array $event): array => [$event['type'], $event['body']], $result['events']));
    }

    #[TestDox('The current type writes no event')]
    public function testCurrentTypeWritesNoEvent(): void
    {
        $requestId = $this->openedRequest();

        $result = self::requestCommand($this->client, $requestId, 'type', ['type' => 'change']);

        self::assertSame([], $result['events']);
    }

    #[TestDox('Q25 sets the group, trimmed, and null removes it')]
    public function testGroupIsSetAndRemoved(): void
    {
        $requestId = $this->openedRequest();

        $set = self::requestCommand($this->client, $requestId, 'group', ['group' => ' Logging ']);
        $removed = self::requestCommand($this->client, $requestId, 'group', ['group' => null]);

        self::assertSame([['request.regrouped', 'Logging']], array_map(static fn (array $event): array => [$event['type'], $event['body']], $set['events']));
        self::assertSame('Logging', $set['request']['group']);
        self::assertSame([['request.regrouped', null]], array_map(static fn (array $event): array => [$event['type'], $event['body']], $removed['events']));
        self::assertNull($removed['request']['group']);
    }

    #[TestDox('A group with a line break gets 422 invalid_input')]
    public function testGroupWithLineBreakIsRefused(): void
    {
        $requestId = $this->openedRequest();

        self::assertApiError(self::apiRequest($this->client, 'POST', "/api/v1/requests/{$requestId}/group", ['group' => "Log\nging"]), 422, 'invalid_input');
    }

    #[TestDox('A body without group gets 422 invalid_input on group and keeps the group')]
    public function testMissingGroupIsRefused(): void
    {
        $requestId = $this->openedRequest(['group' => 'Tax rounding']);

        $error = self::assertApiError(self::apiRequest($this->client, 'POST', "/api/v1/requests/{$requestId}/group", ['grop' => null]), 422, 'invalid_input');

        self::assertSame(['group'], array_column($error['details']['violations'] ?? [], 'field'));
        self::assertSame('Tax rounding', self::readRequest($this->client, $requestId)['group']);
    }

    #[TestDox('A request in progress gets 409 invalid_transition')]
    public function testInProgressIsRefused(): void
    {
        $requestId = $this->openedRequest();
        self::agentRequest($this->client, $this->secret(), 'POST', "/api/v1/requests/{$requestId}/claim");

        $error = self::assertApiError(self::apiRequest($this->client, 'POST', "/api/v1/requests/{$requestId}/type", ['type' => 'rule']), 409, 'invalid_transition');

        self::assertSame('set_type', $error['details']['action'] ?? null);
    }

    #[TestDox('A pending suggestion gets 409 invalid_transition for both')]
    public function testPendingSuggestionIsRefused(): void
    {
        $suggested = self::agentRequest($this->client, $this->secret(), 'POST', "/api/v1/reviews/{$this->reviewId}/suggestions", ['title' => 'Round half cents up', 'body' => 'Round half cents up.'], 201);
        $requestId = (string) $suggested['request']['id'];

        self::assertApiError(self::apiRequest($this->client, 'POST', "/api/v1/requests/{$requestId}/type", ['type' => 'question']), 409, 'invalid_transition');
        self::assertApiError(self::apiRequest($this->client, 'POST', "/api/v1/requests/{$requestId}/group", ['group' => 'Logging']), 409, 'invalid_transition');
    }

    #[TestDox('A bearer token gets 403 forbidden')]
    public function testBearerTokenGetsForbidden(): void
    {
        $requestId = $this->openedRequest();

        $response = self::bearerRequest($this->client, $this->secret(), 'POST', "/api/v1/requests/{$requestId}/group", ['group' => 'Logging']);

        self::assertSame(CurrentActor::SESSION_ONLY, self::assertApiError($response, 403, 'forbidden')['message']);
    }

    #[TestDox('A closed review gives 409 review_closed')]
    public function testClosedReviewIsRefused(): void
    {
        $requestId = $this->openedRequest();
        self::assertApiResponse(self::apiRequest($this->client, 'POST', "/api/v1/reviews/{$this->reviewId}/close"), 200, 'review.schema.json');

        self::assertApiError(self::apiRequest($this->client, 'POST', "/api/v1/requests/{$requestId}/type", ['type' => 'rule']), 409, 'review_closed');
    }

    #[TestDox('The agent finds a regrouped request with list_requests, and claim_request returns the new type and group')]
    public function testAgentReadsTheNewValues(): void
    {
        $requestId = $this->openedRequest(['group' => 'Tax rounding']);
        self::requestCommand($this->client, $requestId, 'group', ['group' => 'Logging']);
        self::requestCommand($this->client, $requestId, 'type', ['type' => 'rule']);
        $mcp = new McpTestClient($this->client, $this->secret());

        $listed = self::assertToolResult($mcp, $mcp->callTool('list_requests', ['review' => $this->reviewId, 'group' => 'Logging']), 'list_requests');
        $claimed = self::assertToolResult($mcp, $mcp->callTool('claim_request', ['id' => $requestId]), 'claim_request');

        self::assertSame([$requestId], array_column($listed['items'], 'id'));
        self::assertSame(['rule', 'Logging'], [$claimed['request']['type'], $claimed['request']['group']]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function openedRequest(array $fields = []): string
    {
        $body = ['anchor' => ['kind' => 'file', 'path' => 'README.md'], 'body' => 'Use `Money` instead of `float` for totals.', ...$fields];

        return (string) self::assertApiResponse(self::apiRequest($this->client, 'POST', "/api/v1/reviews/{$this->reviewId}/requests", $body), 201, 'request.schema.json')['id'];
    }

    private function secret(): string
    {
        return self::storeToken($this->user)[1];
    }
}
