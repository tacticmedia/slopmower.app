<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp;

use App\Mcp\ToolCall;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ToolCallTest extends KernelTestCase
{
    #[TestDox('withoutNulls leaves out each null member of an object at any depth, and keeps the items of a list, an empty list, false, and 0')]
    public function testWithoutNulls(): void
    {
        $result = ToolCall::withoutNulls([
            'key' => 'SM-1',
            'claim' => null,
            'allowedStatuses' => [],
            'planApproved' => false,
            'chars' => 0,
            'issue' => ['key' => 'SM-2', 'title' => null, 'requester' => ['kind' => 'user', 'agentName' => null]],
            'items' => [['id' => 'a', 'body' => null], ['id' => 'b', 'body' => 'Text']],
            'questions' => ['Why?', null],
        ]);

        self::assertSame([
            'key' => 'SM-1',
            'allowedStatuses' => [],
            'planApproved' => false,
            'chars' => 0,
            'issue' => ['key' => 'SM-2', 'requester' => ['kind' => 'user']],
            'items' => [['id' => 'a'], ['id' => 'b', 'body' => 'Text']],
            'questions' => ['Why?', null],
        ], $result);
    }

    #[TestDox('withoutNulls keeps an object whose members are all null as an empty JSON object')]
    public function testObjectOfNullsStaysAnObject(): void
    {
        self::assertSame('{"key":"SM-1","claim":{}}', json_encode(ToolCall::withoutNulls(['key' => 'SM-1', 'claim' => ['holder' => null, 'session' => null]]), \JSON_THROW_ON_ERROR));
    }
}
