<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Command;

final class NodeMigration
{
    public readonly NodeMigrationFilters $filters;
    public readonly NodeMigrationTransformations $transformations;

    public function __construct(
        ?NodeMigrationFilters $filters = null,
        ?NodeMigrationTransformations $transformations = null,
    ) {
        $this->filters = $filters ?? NodeMigrationFilters::create();
        $this->transformations = $transformations ?? NodeMigrationTransformations::create();
    }

    public static function create(): self
    {
        return new self();
    }

    public function withFilters(NodeMigrationFilter ...$filters): self
    {
        return new self(NodeMigrationFilters::create(...$filters), $this->transformations);
    }

    public function withTransformations(NodeMigrationTransformation ...$transformations): self
    {
        return new self($this->filters, NodeMigrationTransformations::create(...$transformations));
    }
}
