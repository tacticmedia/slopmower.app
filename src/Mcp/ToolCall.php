<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Application\RateLimits;
use App\Domain\Error\DomainError;
use App\Domain\Error\ErrorCode;
use App\Serializer\Normalizer\ActorNormalizer;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Psr\Log\LoggerInterface;
use Sentry\State\HubInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * The adapter of docs/specs/mcp.md section 3 that each tool of `App\Mcp\Tool` runs in: the normalizers of REST, each
 * actor and issue party as its kind and name (D170), the result without its null members as structuredContent and as
 * compact JSON text (D159), and every failure as an isError result, because the SDK turns any other exception into a
 * bare -32603.
 */
final readonly class ToolCall
{
    public function __construct(
        private RateLimits $rateLimits,
        private NormalizerInterface $normalizer,
        private LoggerInterface $logger,
        // The Sentry bundle runs in prod only.
        private ?HubInterface $sentryHub = null,
    ) {
    }

    /**
     * Consumes the rate limits of the call first.
     *
     * @param \Closure(): (object|array<string, mixed>) $call
     *
     * @throws ToolCallException With the Error JSON as its message
     */
    public function run(string $tool, \Closure $call): CallToolResult
    {
        try {
            $this->rateLimits->consumeCall();
            $normalized = $this->normalizer->normalize($call(), 'json', [ActorNormalizer::NAME_ONLY => true]);
        } catch (DomainError $error) {
            throw new ToolCallException($this->errorJson($error->code(), $error->getMessage(), $error->details()), previous: $error);
        } catch (\Throwable $throwable) {
            $this->logger->error('The MCP tool {tool} failed.', ['tool' => $tool, 'exception' => $throwable]);
            $this->sentryHub?->captureException($throwable);

            throw new ToolCallException($this->errorJson(ErrorCode::InternalError, 'An unexpected error occurred.', null));
        }

        \assert(\is_array($normalized));
        $result = self::withoutNulls($normalized);

        return new CallToolResult([new TextContent(json_encode($result, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE))], structuredContent: $result);
    }

    /**
     * Leaves out each member of an object whose value is null, at any depth. A list keeps each item.
     *
     * @param array<mixed> $value A normalized JSON value
     *
     * @return array<mixed>|\stdClass An object whose members are all null stays an object
     */
    public static function withoutNulls(array $value): array|\stdClass
    {
        if (array_is_list($value)) {
            return array_map(static fn (mixed $item): mixed => \is_array($item) ? self::withoutNulls($item) : $item, $value);
        }

        $members = [];

        foreach ($value as $name => $member) {
            if (null !== $member) {
                $members[$name] = \is_array($member) ? self::withoutNulls($member) : $member;
            }
        }

        return [] === $members ? new \stdClass() : $members;
    }

    /**
     * @param array<string, mixed>|null $details
     */
    private function errorJson(ErrorCode $code, string $message, ?array $details): string
    {
        return json_encode(
            ['error' => ['code' => $code->value, 'message' => $message, 'details' => $this->normalizer->normalize($details, 'json')]],
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE,
        );
    }
}
