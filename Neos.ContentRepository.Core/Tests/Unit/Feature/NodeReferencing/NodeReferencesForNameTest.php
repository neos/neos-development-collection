<?php

declare(strict_types=1);

namespace Neos\ContentRepository\Core\Tests\Unit\Feature\NodeReferencing;

use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\NodeReferencesForName;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\NodeReferenceToWrite;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\SerializedNodeReference;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\SerializedNodeReferencesForName;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateIds;
use Neos\ContentRepository\Core\SharedModel\Node\ReferenceName;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class NodeReferencesForNameTest extends TestCase
{
    #[Test]
    public function fromTargetsWithNumericIds(): void
    {
        $references = NodeReferencesForName::fromTargets(ReferenceName::fromString('refs'), NodeAggregateIds::fromArray(['abc', '123']));
        self::assertSame(['abc', '123'], array_map(static fn (NodeReferenceToWrite $reference) => $reference->targetNodeAggregateId->value, $references->references));
    }

    #[Test]
    public function serializedFromTargetsWithNumericIds(): void
    {
        $references = SerializedNodeReferencesForName::fromTargets(ReferenceName::fromString('refs'), NodeAggregateIds::fromArray(['abc', '123']));
        self::assertSame(['abc', '123'], array_map(static fn (SerializedNodeReference $reference) => $reference->targetNodeAggregateId->value, $references->references));
    }
}
