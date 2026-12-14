<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Command;

class NodeMigrationFilters
{
    private function __construct(
        /** @var NodeMigrationFilter[] */
        public readonly array $filters
    ) {
    }

    public static function create(NodeMigrationFilter ...$filters): self
    {
        return new self($filters);
    }

    /**
     * @return array<int,array{type: string, settings: array<string,mixed>}>
     */
    public function forFilterFactory(): array
    {
        return array_map(fn (NodeMigrationFilter $filter) => ($filter->forFilterFactory()), $this->filters);
    }
}
