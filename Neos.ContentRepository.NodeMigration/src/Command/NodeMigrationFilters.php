<?php
declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Command;

class NodeMigrationFilters
{
    private function __construct(
        /** @var NodeMigrationFilter[] */
        public readonly array $filters
    )
    {
    }

    public static function create(NodeMigrationFilter ...$filters): self
    {
        return new self($filters);
    }

    public function forFilterFactory(): array {
        return array_map(fn(NodeMigrationFilter $filter) => ($filter->forFilterfactory()), $this->filters);
    }
}
