<?php

declare(strict_types=1);

namespace Neos\ContentRepository\Core\Tests\Unit\SharedModel\Node;

use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateIds;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class NodeAggregateIdsTest extends TestCase
{
    #[Test]
    public function constructWithNumericIds()
    {
        $ids = NodeAggregateIds::fromArray(['123']);
        self::assertSame(['123'], $ids->toStringArray());
        self::assertTrue($ids->contain(NodeAggregateId::fromString('123')));

        $ids = NodeAggregateIds::fromArray(['abc', '123']);
        self::assertSame(['abc', '123'], $ids->toStringArray());
        self::assertTrue($ids->contain(NodeAggregateId::fromString('123')));
        self::assertTrue($ids->contain(NodeAggregateId::fromString('abc')));

        $ids = NodeAggregateIds::fromArray(['123', 'abc']);
        self::assertSame(['123', 'abc'], $ids->toStringArray());
        self::assertTrue($ids->contain(NodeAggregateId::fromString('123')));
    }

    #[Test]
    public function jsonRepresentation()
    {
        self::assertSame('[]', NodeAggregateIds::createEmpty()->toJson());
        self::assertSame('["abc","def"]', NodeAggregateIds::fromArray(['abc', 'def'])->toJson());
        self::assertSame('["abc","123","0"]', NodeAggregateIds::fromArray(['abc', '123', '0'])->toJson());
        self::assertSame('["def","abc"]', NodeAggregateIds::fromArray(['def', 'abc', 'def'])->toJson());
    }

    #[Test]
    public function fromJsonStringSupportsListsAndLegacyObjects()
    {
        self::assertSame(['abc', '123'], NodeAggregateIds::fromJsonString('["abc","123","abc"]')->toStringArray());
        self::assertSame(['abc', '123'], NodeAggregateIds::fromJsonString('{"abc":"abc","123":"123"}')->toStringArray());
    }

    #[Test]
    public function createRemovesDuplicates()
    {
        $ids = NodeAggregateIds::create(NodeAggregateId::fromString('123'), NodeAggregateId::fromString('abc'), NodeAggregateId::fromString('123'));
        self::assertCount(2, $ids);
        self::assertSame(['123', 'abc'], $ids->toStringArray());
    }
}
