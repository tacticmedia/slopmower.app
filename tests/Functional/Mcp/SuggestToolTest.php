<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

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
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The flat anchor parameters and the diff of suggest_request, docs/specs/mcp.md section 4.17.
 */
final class SuggestToolTest extends WebTestCase
{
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

    #[TestDox('Anchor parameters without anchorKind, or anchorKind without path, give isError invalid_input')]
    public function testAnchorParametersMustAgreeWithAnchorKind(): void
    {
        $this->useTemporaryLocalSources();
        $this->newSource()->commit(self::codeFiles());
        $client = static::createClient();
        $user = self::signIn($client);
        $reviewId = self::startCodeReview($client);
        $mcp = new McpTestClient($client, self::storeToken($user)[1]);
        $body = 'Round half cents up.';

        $withoutKind = self::assertToolError($mcp->callTool('suggest_request', ['review' => $reviewId, 'title' => $body, 'body' => $body, 'path' => self::INVOICE_TOTALS, 'startLine' => 3]), 'invalid_input');
        $withoutPath = self::assertToolError($mcp->callTool('suggest_request', ['review' => $reviewId, 'title' => $body, 'body' => $body, 'anchorKind' => 'file']), 'invalid_input');

        self::assertSame(['path', 'startLine'], array_column($withoutKind['details']['violations'] ?? [], 'field'));
        self::assertSame(['path'], array_column($withoutPath['details']['violations'] ?? [], 'field'));
        self::assertSame(0, self::assertApiResponse(self::apiRequest($client, 'GET', "/api/v1/reviews/{$reviewId}/requests"), 200, 'lists.schema.json#/$defs/RequestPage')['total']);
    }

    #[TestDox('suggest_request stores the diff, and get_request returns it on the first thread entry')]
    public function testSuggestRequestStoresTheDiff(): void
    {
        $this->useTemporaryLocalSources();
        $this->newSource()->commit(self::codeFiles());
        $client = static::createClient();
        $user = self::signIn($client);
        $reviewId = self::startCodeReview($client);
        $mcp = new McpTestClient($client, self::storeToken($user)[1]);
        $diff = "diff --git a/src/Billing/InvoiceTotals.php b/src/Billing/InvoiceTotals.php\n--- a/src/Billing/InvoiceTotals.php\n+++ b/src/Billing/InvoiceTotals.php\n@@ -4 +4 @@\n-        return 1;\n+        return 2;\n";

        $suggested = self::assertToolResult($mcp, $mcp->callTool('suggest_request', ['review' => $reviewId, 'title' => 'Return 2', 'body' => 'Return 2.', 'diff' => $diff]), 'suggest_request');
        $request = self::assertToolResult($mcp, $mcp->callTool('get_request', ['id' => $suggested['request']['id']]), 'get_request');

        self::assertSame(['request.opened', $diff], [$request['thread'][0]['type'], $request['thread'][0]['diff']]);
    }

    #[TestDox('get_request after an accept with an edited text returns the edited body')]
    public function testGetRequestReturnsTheEditedBody(): void
    {
        $this->useTemporaryLocalSources();
        $this->newSource()->commit(self::codeFiles());
        $client = static::createClient();
        $user = self::signIn($client);
        $reviewId = self::startCodeReview($client);
        $mcp = new McpTestClient($client, self::storeToken($user)[1]);
        $suggested = self::assertToolResult($mcp, $mcp->callTool('suggest_request', ['review' => $reviewId, 'title' => 'Return 2', 'body' => 'Return 2.']), 'suggest_request');
        $requestId = (string) $suggested['request']['id'];

        self::requestCommand($client, $requestId, 'accept-suggestion', ['body' => 'Return 2, also in `tax()`.']);
        $request = self::assertToolResult($mcp, $mcp->callTool('get_request', ['id' => $requestId]), 'get_request');

        self::assertSame(['Return 2, also in `tax()`.', 'Return 2.'], [$request['body'], $request['thread'][0]['body']]);
    }
}
