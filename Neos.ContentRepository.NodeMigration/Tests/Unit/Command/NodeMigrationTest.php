<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Tests\Unit\Command;

use Neos\ContentRepository\NodeMigration\Command\NodeMigration;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationFilter;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationFilters;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationTransformation;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationTransformations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class NodeMigrationTest extends TestCase
{
    #[Test]
    public function createDefaultsToEmptySteps(): void
    {
        $migration = NodeMigration::create();

        self::assertSame([], $migration->filters->filters);
        self::assertSame([], $migration->transformations->transformations);
    }

    #[Test]
    public function fluentBuildEqualsConstructorBuild(): void
    {
        $filter = NodeMigrationFilter::nodeType('Acme:Document');
        $transformation = NodeMigrationTransformation::changeNodeType('Acme:NewDocument');

        self::assertEquals(
            new NodeMigration(NodeMigrationFilters::create($filter), NodeMigrationTransformations::create($transformation)),
            NodeMigration::create()->withFilters($filter)->withTransformations($transformation),
        );
    }

    #[Test]
    public function withersDoNotMutateAndKeepTheOtherSide(): void
    {
        $filter = NodeMigrationFilter::nodeName('main');
        $transformation = NodeMigrationTransformation::removeProperty('old');

        $empty = NodeMigration::create();
        $withTransformation = $empty->withTransformations($transformation);
        $withBoth = $withTransformation->withFilters($filter);

        self::assertSame([], $empty->transformations->transformations);
        self::assertSame([], $withTransformation->filters->filters);
        self::assertSame([$filter], $withBoth->filters->filters);
        self::assertSame([$transformation], $withBoth->transformations->transformations);
    }
}
