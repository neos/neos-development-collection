<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Command;

class NodeMigrationTransformations
{
    private function __construct(
        /** @var NodeMigrationTransformation[] */
        public readonly array $transformations
    ) {
    }

    public static function create(NodeMigrationTransformation ...$transformations): self
    {
        return new self($transformations);
    }

    /**
     * @return array<int,array{type: string, settings: array<string,mixed>}>
     */
    public function forTransformationFactory(): array
    {
        return array_map(fn (NodeMigrationTransformation $transformation) => ($transformation->forTransformationFactory()), $this->transformations);
    }
}
