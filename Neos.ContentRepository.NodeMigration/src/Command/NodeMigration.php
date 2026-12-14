<?php
declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Command;

class NodeMigration
{
    public function __construct(
        public readonly NodeMigrationFilters $filters,
        public readonly NodeMigrationTransformations $transformations,
    )
    {
    }
}
