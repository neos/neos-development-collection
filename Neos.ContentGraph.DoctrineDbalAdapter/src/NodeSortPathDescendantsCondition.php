<?php

declare(strict_types=1);

namespace Neos\ContentGraph\DoctrineDbalAdapter;

use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\NodeSortPath;
use Neos\ContentRepository\Dbal\Query\Parameter;
use Neos\ContentRepository\Dbal\Query\Parameters;
use Neos\ContentRepository\Dbal\Query\SqlWhereConditionInterface;

/**
 * Matches the descendants of any of the given sort paths, but not the sort paths themselves
 *
 * The beginning of a sort path is the sort path of its ancestor, so it is looked up in one list per depth.
 * In contrast to one {@see NodeSortPathRangeCondition} per sort path, not every row has to be compared with every sort path,
 * which is slow for thousands of them.
 *
 * As it cannot make use of an index, it should be combined with a range condition.
 *
 * @internal
 */
final readonly class NodeSortPathDescendantsCondition implements SqlWhereConditionInterface
{
    /**
     * @param non-empty-array<int, non-empty-list<string>> $sortPathsByDepth
     */
    private function __construct(
        private array $sortPathsByDepth,
    ) {
    }

    public static function forNodeSortPaths(NodeSortPath ...$nodeSortPaths): self
    {
        if ($nodeSortPaths === []) {
            throw new \InvalidArgumentException('NodeSortPaths to filter must not be empty', 1797609600);
        }
        $sortPathsByDepth = [];
        foreach ($nodeSortPaths as $nodeSortPath) {
            $sortPathsByDepth[$nodeSortPath->getDepth()][] = $nodeSortPath->value;
        }
        return new self($sortPathsByDepth);
    }

    public function getParameters(): Parameters
    {
        $parameters = [];
        foreach ($this->sortPathsByDepth as $depth => $sortPaths) {
            $parameters[] = Parameter::stringArray('ancestorSortPaths' . $depth, $sortPaths);
        }
        return Parameters::create(...$parameters);
    }

    public function toWhereSql(string $alias): string
    {
        $prefix = $alias !== '' ? "$alias." : '';

        $conditions = [];
        foreach (array_keys($this->sortPathsByDepth) as $depth) {
            // a sort path of depth n has n + 1 segments
            $numberOfSegments = $depth + 1;
            $conditions[] = "({$prefix}depth > {$depth} AND SUBSTRING_INDEX({$prefix}sortpath, '/', {$numberOfSegments}) IN (:ancestorSortPaths{$depth}))";
        }
        return '(' . implode(' OR ', $conditions) . ')';
    }
}
