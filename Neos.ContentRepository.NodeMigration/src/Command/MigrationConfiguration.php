<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Command;

abstract class MigrationConfiguration
{
    /** @var NodeMigration[]  */
    public readonly array $migrations;

    public function __construct(
        public readonly ?string $comments = null,
        public readonly ?string $warnings = null,
        NodeMigration ...$migrations
    ) {
        $this->migrations = $migrations;
    }

    abstract public static function create(): static;

    /**
     * @param array<string, mixed> $configuration
     */
    public static function fromArray(array $configuration): self
    {
        $migrations = array_map(
            fn (array $migration) => new NodeMigration(
                NodeMigrationFilters::create(...array_map(
                    fn (array $filter) => new NodeMigrationFilter($filter['type'], $filter['settings'] ?? []),
                    $migration['filters'] ?? []
                )),
                NodeMigrationTransformations::create(...array_map(
                    fn (array $transformation) => new NodeMigrationTransformation($transformation['type'], $transformation['settings'] ?? []),
                    $migration['transformations'] ?? []
                )),
            ),
            $configuration['migration'] ?? []
        );

        return new class ($configuration['comments'] ?? null, $configuration['warnings'] ?? null, ...$migrations) extends MigrationConfiguration {
            public static function create(): static
            {
                throw new \BadMethodCallException('A migration built from an array is created through MigrationConfiguration::fromArray().', 1765708800);
            }
        };
    }
}
