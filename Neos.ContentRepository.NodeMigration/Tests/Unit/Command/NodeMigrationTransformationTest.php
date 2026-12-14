<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Tests\Unit\Command;

use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\DimensionSpace\InterDimensionalVariationGraph;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyConverter;
use Neos\ContentRepository\Core\NodeType\NodeTypeManager;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyName;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationTransformation;
use Neos\ContentRepository\NodeMigration\NodeMigrationServiceFactory;
use Neos\ContentRepository\NodeMigration\Transformation\PropertyConverterAwareTransformationFactoryInterface;
use Neos\ContentRepository\NodeMigration\Transformation\TransformationFactoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Expected settings follow https://neos.readthedocs.io/en/latest/References/NodeMigrations.html
 */
class NodeMigrationTransformationTest extends TestCase
{
    /**
     * @return iterable<string, array{NodeMigrationTransformation, string, array<string, mixed>}>
     */
    public static function transformations(): iterable
    {
        $es = DimensionSpacePoint::fromArray(['language' => 'es', 'country' => 'es']);
        $ar = DimensionSpacePoint::fromArray(['language' => 'es', 'country' => 'ar']);

        yield 'AddDimensionShineThrough' => [
            NodeMigrationTransformation::addDimensionShineThrough($es, $ar),
            'AddDimensionShineThrough',
            ['from' => ['language' => 'es', 'country' => 'es'], 'to' => ['language' => 'es', 'country' => 'ar']],
        ];
        yield 'AddNewProperty' => [
            NodeMigrationTransformation::addNewProperty(PropertyName::fromString('mapPosition'), 'string', '47.37, 8.53'),
            'AddNewProperty',
            ['newPropertyName' => 'mapPosition', 'type' => 'string', 'serializedValue' => '47.37, 8.53'],
        ];
        yield 'ChangeNodeType with defaults' => [
            NodeMigrationTransformation::changeNodeType('Vendor.Site:Document.Page'),
            'ChangeNodeType',
            ['newType' => 'Vendor.Site:Document.Page', 'forceDeleteNonMatchingChildren' => false],
        ];
        yield 'ChangeNodeType forcing deletion' => [
            NodeMigrationTransformation::changeNodeType(NodeTypeName::fromString('Vendor.Site:Document.Page'), true),
            'ChangeNodeType',
            ['newType' => 'Vendor.Site:Document.Page', 'forceDeleteNonMatchingChildren' => true],
        ];
        yield 'ChangePropertyTypeFromScalarToBackedEnum' => [
            NodeMigrationTransformation::changePropertyTypeFromScalarToBackedEnum('someValue'),
            'ChangePropertyTypeFromScalarToBackedEnum',
            ['property' => 'someValue'],
        ];
        yield 'ChangePropertyValue with new value only' => [
            NodeMigrationTransformation::changePropertyValue('title', 'this is a prefix to {current}'),
            'ChangePropertyValue',
            ['property' => 'title', 'newSerializedValue' => 'this is a prefix to {current}'],
        ];
        yield 'ChangePropertyValue with search and replace only' => [
            NodeMigrationTransformation::changePropertyValue('title', search: 'foo', replace: ''),
            'ChangePropertyValue',
            ['property' => 'title', 'search' => 'foo', 'replace' => ''],
        ];
        yield 'ChangePropertyValue with all options' => [
            NodeMigrationTransformation::changePropertyValue('title', 'prefix {__my_unique_placeholder}', 'a', '0', '__my_unique_placeholder'),
            'ChangePropertyValue',
            [
                'property' => 'title',
                'newSerializedValue' => 'prefix {__my_unique_placeholder}',
                'search' => 'a',
                'replace' => '0',
                'currentValuePlaceholder' => '__my_unique_placeholder',
            ],
        ];
        yield 'MoveDimensionSpacePoint' => [
            NodeMigrationTransformation::moveDimensionSpacePoint($es, $ar),
            'MoveDimensionSpacePoint',
            ['from' => ['language' => 'es', 'country' => 'es'], 'to' => ['language' => 'es', 'country' => 'ar']],
        ];
        yield 'RemoveNode' => [
            NodeMigrationTransformation::removeNode(DimensionSpacePoint::fromArray(['country' => 'ar'])),
            'RemoveNode',
            ['overriddenDimensionSpacePoint' => ['country' => 'ar']],
        ];
        yield 'RemoveProperty' => [
            NodeMigrationTransformation::removeProperty('title'),
            'RemoveProperty',
            ['property' => 'title'],
        ];
        yield 'RenameNodeAggregate' => [
            NodeMigrationTransformation::renameNodeAggregate(NodeName::fromString('main')),
            'RenameNodeAggregate',
            ['newNodeName' => 'main'],
        ];
        yield 'RenameProperty' => [
            NodeMigrationTransformation::renameProperty('text', PropertyName::fromString('newText')),
            'RenameProperty',
            ['from' => 'text', 'to' => 'newText'],
        ];
        yield 'StripTagsOnProperty' => [
            NodeMigrationTransformation::stripTagsOnProperty('title'),
            'StripTagsOnProperty',
            ['property' => 'title'],
        ];
        yield 'UpdateRootNodeAggregateDimensions' => [
            NodeMigrationTransformation::updateRootNodeAggregateDimensions('Neos.Neos:Sites'),
            'UpdateRootNodeAggregateDimensions',
            ['nodeType' => 'Neos.Neos:Sites'],
        ];
    }

    /**
     * @param array<string, mixed> $expectedSettings
     */
    #[Test]
    #[DataProvider('transformations')]
    public function createsDocumentedTypeAndSettings(NodeMigrationTransformation $transformation, string $expectedType, array $expectedSettings): void
    {
        self::assertSame(
            ['type' => $expectedType, 'settings' => $expectedSettings],
            $transformation->forTransformationFactory()
        );
    }

    #[Test]
    #[DataProvider('transformations')]
    public function registeredTransformationFactoryAcceptsSettings(NodeMigrationTransformation $transformation): void
    {
        $transformationFactories = (new \ReflectionProperty(NodeMigrationServiceFactory::class, 'transformationFactories'))
            ->getValue(NodeMigrationServiceFactory::createDefault());
        self::assertArrayHasKey($transformation->type, $transformationFactories);

        $transformationFactory = new $transformationFactories[$transformation->type]();
        $contentRepository = self::contentRepositoryStub();

        if ($transformationFactory instanceof PropertyConverterAwareTransformationFactoryInterface) {
            $propertyConverter = (new \ReflectionClass(PropertyConverter::class))->newInstanceWithoutConstructor();
            $transformationFactory->build($transformation->settings, $contentRepository, $propertyConverter);
            return;
        }

        self::assertInstanceOf(TransformationFactoryInterface::class, $transformationFactory);
        $transformationFactory->build($transformation->settings, $contentRepository);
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
