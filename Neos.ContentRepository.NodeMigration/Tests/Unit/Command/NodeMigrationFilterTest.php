<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Tests\Unit\Command;

use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\DimensionSpace\InterDimensionalVariationGraph;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\NodeType\NodeTypeManager;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyName;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationFilter;
use Neos\ContentRepository\NodeMigration\Filter\FilterFactoryInterface;
use Neos\ContentRepository\NodeMigration\NodeMigrationServiceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Expected settings follow https://neos.readthedocs.io/en/latest/References/NodeMigrations.html
 */
class NodeMigrationFilterTest extends TestCase
{
    /**
     * @return iterable<string, array{NodeMigrationFilter, string, array<string, mixed>}>
     */
    public static function filters(): iterable
    {
        yield 'DimensionSpacePoints with defaults' => [
            NodeMigrationFilter::dimensionSpacePoints(DimensionSpacePointSet::fromArray([['language' => 'de'], ['language' => 'fr']])),
            'DimensionSpacePoints',
            ['points' => [['language' => 'de'], ['language' => 'fr']], 'includeSpecializations' => false],
        ];
        yield 'DimensionSpacePoints including specializations' => [
            NodeMigrationFilter::dimensionSpacePoints(DimensionSpacePointSet::fromArray([['language' => 'de']]), true),
            'DimensionSpacePoints',
            ['points' => [['language' => 'de']], 'includeSpecializations' => true],
        ];
        yield 'NodeName from string' => [
            NodeMigrationFilter::nodeName('main'),
            'NodeName',
            ['nodeName' => 'main'],
        ];
        yield 'NodeName from value object' => [
            NodeMigrationFilter::nodeName(NodeName::fromString('main')),
            'NodeName',
            ['nodeName' => 'main'],
        ];
        yield 'NodeType with defaults' => [
            NodeMigrationFilter::nodeType('Vendor.Site:Document.Page'),
            'NodeType',
            ['nodeType' => 'Vendor.Site:Document.Page', 'withSubTypes' => false, 'exclude' => false],
        ];
        yield 'NodeType with all options' => [
            NodeMigrationFilter::nodeType(NodeTypeName::fromString('Vendor.Site:Document.Page'), true, true),
            'NodeType',
            ['nodeType' => 'Vendor.Site:Document.Page', 'withSubTypes' => true, 'exclude' => true],
        ];
        yield 'PropertyNotEmpty' => [
            NodeMigrationFilter::propertyNotEmpty(PropertyName::fromString('title')),
            'PropertyNotEmpty',
            ['propertyName' => 'title'],
        ];
        yield 'PropertyValue' => [
            NodeMigrationFilter::propertyValue('title', 'Zürich'),
            'PropertyValue',
            ['propertyName' => 'title', 'serializedValue' => 'Zürich'],
        ];
    }

    /**
     * @param array<string, mixed> $expectedSettings
     */
    #[Test]
    #[DataProvider('filters')]
    public function createsDocumentedTypeAndSettings(NodeMigrationFilter $filter, string $expectedType, array $expectedSettings): void
    {
        self::assertSame(
            ['type' => $expectedType, 'settings' => $expectedSettings],
            $filter->forFilterFactory()
        );
    }

    #[Test]
    #[DataProvider('filters')]
    public function registeredFilterFactoryAcceptsSettings(NodeMigrationFilter $filter): void
    {
        $filterFactories = (new \ReflectionProperty(NodeMigrationServiceFactory::class, 'filterFactories'))
            ->getValue(NodeMigrationServiceFactory::createDefault());
        self::assertArrayHasKey($filter->type, $filterFactories);

        $filterFactory = new $filterFactories[$filter->type]();
        self::assertInstanceOf(FilterFactoryInterface::class, $filterFactory);

        $contentRepository = self::contentRepositoryStub();
        $filterFactory->build($filter->settings, $contentRepository);
    }

    private static function contentRepositoryStub(): ContentRepository
    {
        $contentRepository = (new \ReflectionClass(ContentRepository::class))->newInstanceWithoutConstructor();
        \Closure::bind(function () {
            $this->nodeTypeManager = (new \ReflectionClass(NodeTypeManager::class))->newInstanceWithoutConstructor();
            $this->variationGraph = (new \ReflectionClass(InterDimensionalVariationGraph::class))->newInstanceWithoutConstructor();
        }, $contentRepository, ContentRepository::class)();
        return $contentRepository;
    }
}
