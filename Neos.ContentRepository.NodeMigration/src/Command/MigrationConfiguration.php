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
    )
    {
        $this->migrations = $migrations;
    }

    abstract public static function create(): static;
}
