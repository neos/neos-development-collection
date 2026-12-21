<?php

declare(strict_types=1);

namespace Neos\Neos\Tests\Unit\Domain\NodeAnchor;

use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\SerializedPropertyValues;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyConverter;
use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\Projection\ContentGraph\NodeTags;
use Neos\ContentRepository\Core\Projection\ContentGraph\PropertyCollection;
use Neos\ContentRepository\Core\Projection\ContentGraph\Timestamps;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateClassification;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Neos\Neos\Domain\NodeAnchor\DelegatingNodeAnchorGenerator;
use Neos\Neos\Domain\NodeAnchor\ExpressionBasedNodeAnchorGenerator;
use Neos\Neos\Domain\NodeAnchor\NodeAnchorGeneratorInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Serializer\Serializer;

class DelegatingNodeAnchorGeneratorTest extends TestCase
{
    #[Test]
    public function itDelegatesToTheConfiguredGeneratorClass(): void
    {
        $customGenerator = new class () implements NodeAnchorGeneratorInterface {
            public function getAnchor(Node $node): string
            {
                return 'custom-anchor';
            }
        };

        $subject = $this->createSubject([
            'Acme\\Demo\\CustomAnchorGenerator' => $customGenerator,
        ]);

        $generator = $this->resolveGenerator($subject, $this->createNodeType([
            'anchor' => [
                'generatorClass' => 'Acme\\Demo\\CustomAnchorGenerator',
            ],
        ]));

        self::assertSame($customGenerator, $generator);
    }

    #[Test]
    public function itThrowsIfTheConfiguredGeneratorClassIsNoClassName(): void
    {
        $subject = $this->createSubject([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797844307);

        $this->resolveGenerator($subject, $this->createNodeType([
            'anchor' => [
                'generatorClass' => ['not', 'a', 'class', 'name'],
            ],
        ]));
    }

    #[Test]
    public function itThrowsIfTheConfiguredGeneratorClassIsEmpty(): void
    {
        $subject = $this->createSubject([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797844307);

        $this->resolveGenerator($subject, $this->createNodeType([
            'anchor' => [
                'generatorClass' => '',
            ],
        ]));
    }

    #[Test]
    public function itThrowsIfTheConfiguredClassDoesNotImplementTheRequiredInterface(): void
    {
        $subject = $this->createSubject([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797841987);

        $this->resolveGenerator($subject, $this->createNodeType([
            'anchor' => [
                'generatorClass' => 'Acme\\Demo\\NotAnAnchorGenerator',
            ],
        ]));
    }

    #[Test]
    public function itUsesTheExpressionBasedGeneratorForConfiguredAnchorExpressions(): void
    {
        $subject = $this->createSubject([]);

        $generator = $this->resolveGenerator($subject, $this->createNodeType([
            'anchor' => 'my-anchor',
        ]));

        self::assertInstanceOf(ExpressionBasedNodeAnchorGenerator::class, $generator);
        self::assertSame('my-anchor', $generator->getExpression());
    }

    #[Test]
    public function itFallsBackToTheNodeAggregateIdIfNoAnchorIsConfigured(): void
    {
        $subject = $this->createSubject([]);

        $generator = $this->resolveGenerator($subject, $this->createNodeType([]));

        $node = $this->createNode('anchor-test-node');
        self::assertSame('anchor-test-node', $generator->getAnchor($node));
    }

    /**
     * @param array<string,object> $objects
     */
    private function createSubject(array $objects): DelegatingNodeAnchorGenerator
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            static fn (string $objectName): object => $objects[$objectName] ?? match ($objectName) {
                ExpressionBasedNodeAnchorGenerator::class => new ExpressionBasedNodeAnchorGenerator(),
                default => new \stdClass(),
            }
        );

        $contentRepositoryRegistry = (new ReflectionClass(ContentRepositoryRegistry::class))->newInstanceWithoutConstructor();

        return new DelegatingNodeAnchorGenerator($contentRepositoryRegistry, $objectManager);
    }

    /**
     * @param array<string,mixed> $configuration
     */
    private function createNodeType(array $configuration): NodeType
    {
        return new NodeType(NodeTypeName::fromString('Acme:Test'), [], $configuration);
    }

    private function resolveGenerator(DelegatingNodeAnchorGenerator $subject, NodeType $nodeType): NodeAnchorGeneratorInterface
    {
        return (new ReflectionMethod(DelegatingNodeAnchorGenerator::class, 'getDelegatedGenerator'))->invoke($subject, $nodeType);
    }

    private function createNode(string $aggregateId): Node
    {
        $date = new \DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('UTC'));

        return Node::create(
            contentRepositoryId: ContentRepositoryId::fromString('default'),
            workspaceName: WorkspaceName::forLive(),
            dimensionSpacePoint: DimensionSpacePoint::createWithoutDimensions(),
            aggregateId: NodeAggregateId::fromString($aggregateId),
            originDimensionSpacePoint: OriginDimensionSpacePoint::createWithoutDimensions(),
            classification: NodeAggregateClassification::CLASSIFICATION_REGULAR,
            nodeTypeName: NodeTypeName::fromString('Acme:Test'),
            properties: new PropertyCollection(
                SerializedPropertyValues::fromArray([]),
                new PropertyConverter(new Serializer())
            ),
            name: NodeName::fromString('test'),
            tags: NodeTags::createEmpty(),
            timestamps: Timestamps::create(
                created: $date,
                originalCreated: $date,
                lastModified: null,
                originalLastModified: null
            ),
            visibilityConstraints: VisibilityConstraints::createEmpty(),
        );
    }
}
