<?php

declare(strict_types=1);

namespace Neos\ContentGraph\DoctrineDbalAdapter\Tests\Unit;

use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\NodeSortPath;
use Neos\ContentGraph\DoctrineDbalAdapter\NodeSortPathDescendantsCondition;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class NodeSortPathDescendantsConditionTest extends TestCase
{
    #[Test]
    public function sortPathsAreGroupedByDepth(): void
    {
        $condition = NodeSortPathDescendantsCondition::forNodeSortPaths(
            NodeSortPath::fromString('a0/a1'),
            NodeSortPath::fromString('a0/a2/a0'),
            NodeSortPath::fromString('a0/a3'),
        );

        self::assertSame(
            "((h.depth > 1 AND SUBSTRING_INDEX(h.sortpath, '/', 2) IN (:ancestorSortPaths1)) OR (h.depth > 2 AND SUBSTRING_INDEX(h.sortpath, '/', 3) IN (:ancestorSortPaths2)))",
            $condition->toWhereSql('h')
        );
        self::assertSame(
            ['ancestorSortPaths1' => ['a0/a1', 'a0/a3'], 'ancestorSortPaths2' => ['a0/a2/a0']],
            $condition->getParameters()->toDbalValues()
        );
    }

    #[Test]
    public function noSortPathsFail(): void
    {
        $this->expectExceptionCode(1797609600);
        NodeSortPathDescendantsCondition::forNodeSortPaths();
    }
}
