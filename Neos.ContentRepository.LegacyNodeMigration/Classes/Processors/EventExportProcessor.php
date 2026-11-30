<?php

declare(strict_types=1);

namespace Neos\ContentRepository\LegacyNodeMigration\Processors;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\ConversionException;
use League\Flysystem\FilesystemException;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\DimensionSpace\InterDimensionalVariationGraph;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePointSet;
use Neos\ContentRepository\Core\DimensionSpace\VariantType;
use Neos\ContentRepository\Core\EventStore\EventInterface;
use Neos\ContentRepository\Core\EventStore\EventNormalizer;
use Neos\ContentRepository\Core\EventStore\InitiatingEventMetadata;
use Neos\ContentRepository\Core\Feature\Common\InterdimensionalSibling;
use Neos\ContentRepository\Core\Feature\Common\InterdimensionalSiblings;
use Neos\ContentRepository\Core\Feature\NodeCreation\Event\NodeAggregateWithNodeWasCreated;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\PropertyValuesToWrite;
use Neos\ContentRepository\Core\Feature\NodeModification\Event\NodePropertiesWereSet;
use Neos\ContentRepository\Core\Feature\NodeMove\Event\NodeAggregateWasMoved;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\SerializedNodeReferences;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\SerializedNodeReferencesForName;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Event\NodeReferencesWereSet;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodeGeneralizationVariantWasCreated;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodePeerVariantWasCreated;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodeSpecializationVariantWasCreated;
use Neos\ContentRepository\Core\Feature\RootNodeCreation\Event\RootNodeAggregateWithNodeWasCreated;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Event\SubtreeWasTagged;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyConverter;
use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Core\NodeType\NodeTypeManager;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Projection\ContentGraph\NodePath;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateClassification;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateIds;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyNames;
use Neos\ContentRepository\Core\SharedModel\Node\ReferenceName;
use Neos\ContentRepository\Core\SharedModel\Workspace\ContentStreamId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepository\Export\Event\ValueObject\ExportedEvent;
use Neos\ContentRepository\Export\ProcessingContext;
use Neos\ContentRepository\Export\ProcessorInterface;
use Neos\ContentRepository\Export\Severity;
use Neos\ContentRepository\LegacyNodeMigration\Exception\MigrationException;
use Neos\ContentRepository\LegacyNodeMigration\Helpers\HiddenNodeVariant;
use Neos\ContentRepository\LegacyNodeMigration\Helpers\SerializedPropertyValuesAndReferences;
use Neos\ContentRepository\LegacyNodeMigration\Helpers\VisitedNodeAggregate;
use Neos\ContentRepository\LegacyNodeMigration\Helpers\VisitedNodeAggregates;
use Neos\ContentRepository\LegacyNodeMigration\RootNodeTypeMapping;
use Neos\Flow\Persistence\Doctrine\DataTypes\JsonArrayType;
use Neos\Flow\Property\PropertyMapper;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;
use Webmozart\Assert\Assert;

final class EventExportProcessor implements ProcessorInterface
{
    private WorkspaceName $workspaceName;
    private ContentStreamId $contentStreamId;
    private VisitedNodeAggregates $visitedNodes;

    /**
     * @var NodeReferencesWereSet[]
     */
    private array $nodeReferencesWereSetEvents = [];

    /**
     * @var array<int, HiddenNodeVariant>
     */
    private array $hiddenNodeVariants = [];

    private int $numberOfExportedEvents = 0;

    /**
     * The creation date of the node data row currently being processed.
     * It is written as "initiatingTimestamp" into the metadata of every event exported for that row, so the
     * content graph projection uses it as "originalCreated" of the node, instead of the time of the import.
     */
    private ?\DateTimeImmutable $currentInitiatingTimestamp = null;

    /**
     * @var resource|null
     */
    private $eventFileResource;

    /**
     * @param iterable<int, array<string, mixed>> $nodeDataRows
     */
    public function __construct(
        private readonly NodeTypeManager $nodeTypeManager,
        private readonly PropertyMapper $propertyMapper,
        private readonly PropertyConverter $propertyConverter,
        private readonly InterDimensionalVariationGraph $interDimensionalVariationGraph,
        private readonly EventNormalizer $eventNormalizer,
        private readonly RootNodeTypeMapping $rootNodeTypeMapping,
        private readonly iterable $nodeDataRows,
    ) {
        $this->contentStreamId = ContentStreamId::create();
        $this->workspaceName = WorkspaceName::forLive();
        $this->visitedNodes = new VisitedNodeAggregates();
    }

    public function run(ProcessingContext $context): void
    {
        $this->resetRuntimeState();

        foreach ($this->nodeDataRows as $nodeDataRow) {
            $this->currentInitiatingTimestamp = $this->initiatingTimestampFromNodeDataRow($nodeDataRow);
            if ($this->isRootNodePath($nodeDataRow['path'])) {
                $rootNodeTypeName = $this->rootNodeTypeMapping->getByPath($nodeDataRow['path']);
                if ($rootNodeTypeName) {
                    $rootNodeAggregateId = NodeAggregateId::fromString($nodeDataRow['identifier']);
                    $this->visitedNodes->addRootNode($rootNodeAggregateId, $rootNodeTypeName, NodePath::fromString($nodeDataRow['path']), $this->interDimensionalVariationGraph->getDimensionSpacePoints());
                    $this->exportEvent(new RootNodeAggregateWithNodeWasCreated($this->workspaceName, $this->contentStreamId, $rootNodeAggregateId, $rootNodeTypeName, $this->interDimensionalVariationGraph->getDimensionSpacePoints(), NodeAggregateClassification::CLASSIFICATION_ROOT));
                    continue;
                }
            }
            $this->processNodeData($context, $nodeDataRow);
        }
        // the events below are not exported for a single node data row, so they keep the time of the import
        $this->currentInitiatingTimestamp = null;
        // Disable nodes, when the full import is done.
        // The affected dimension space points are resolved only now, when all variants of each node aggregate
        // are known, so a hidden variant does not disable variants of other dimensions created after it.
        foreach ($this->hiddenNodeVariants as $hiddenNodeVariant) {
            $this->exportEvent(new SubtreeWasTagged(
                $this->workspaceName,
                $this->contentStreamId,
                $hiddenNodeVariant->nodeAggregateId,
                $this->visitedNodes->getByNodeAggregateId($hiddenNodeVariant->nodeAggregateId)->resolveAffectedDimensionSpacePoints($hiddenNodeVariant->originDimensionSpacePoint, $this->interDimensionalVariationGraph),
                NeosSubtreeTag::disabled()
            ));
        }
        // Set References, now when the full import is done.
        foreach ($this->nodeReferencesWereSetEvents as $nodeReferencesWereSetEvent) {
            $this->exportEvent($nodeReferencesWereSetEvent);
        }

        try {
            $context->files->writeStream('events.jsonl', $this->eventFileResource);
        } catch (FilesystemException $e) {
            throw new \RuntimeException(sprintf('Failed to write events.jsonl: %s', $e->getMessage()), 1729506930, $e);
        }
    }

    /** ----------------------------- */

    private function resetRuntimeState(): void
    {
        $this->visitedNodes = new VisitedNodeAggregates();
        $this->nodeReferencesWereSetEvents = [];
        $this->currentInitiatingTimestamp = null;
        $this->hiddenNodeVariants = [];
        $this->numberOfExportedEvents = 0;
        $this->eventFileResource = fopen('php://temp/maxmemory:5242880', 'rb+') ?: null;
        Assert::resource($this->eventFileResource, null, 'Failed to create temporary event file resource');
    }

    private function exportEvent(EventInterface $event): void
    {
        $normalizedEvent = $this->eventNormalizer->normalize($event);
        try {
            $exportedEventPayload = json_decode($normalizedEvent->data->value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(sprintf('Failed to JSON-decode "%s": %s', $normalizedEvent->data->value, $e->getMessage()), 1723032243, $e);
        }
        // do not export crid and workspace as they are always imported into a single workspace
        unset($exportedEventPayload['contentStreamId'], $exportedEventPayload['workspaceName']);
        $exportedEvent = new ExportedEvent(
            $normalizedEvent->id->value,
            $normalizedEvent->type->value,
            $exportedEventPayload,
            $this->currentInitiatingTimestamp !== null
                ? [InitiatingEventMetadata::INITIATING_TIMESTAMP => $this->currentInitiatingTimestamp->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM)]
                : [],
        );
        assert($this->eventFileResource !== null);
        fwrite($this->eventFileResource, $exportedEvent->toJson() . chr(10));
        $this->numberOfExportedEvents++;
    }

    /**
     * The legacy "creationdatetime" column has no time zone; it is read in the PHP default time zone (in which
     * Flow wrote it), like the "hiddenbeforedatetime" column in {@see isNodeHidden()}
     *
     * @param array<string, mixed> $nodeDataRow
     */
    private function initiatingTimestampFromNodeDataRow(array $nodeDataRow): ?\DateTimeImmutable
    {
        if (empty($nodeDataRow['creationdatetime'])) {
            return null;
        }
        try {
            return new \DateTimeImmutable($nodeDataRow['creationdatetime']);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $nodeDataRow
     */
    private function processNodeData(ProcessingContext $context, array $nodeDataRow): void
    {
        $nodeAggregateId = NodeAggregateId::fromString($nodeDataRow['identifier']);

        try {
            $dimensionArray = json_decode($nodeDataRow['dimensionvalues'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new MigrationException(sprintf('Failed to parse dimensionvalues "%s": %s', $nodeDataRow['dimensionvalues'], $exception->getMessage()), 1652967873, $exception);
        }
        /** @noinspection PhpDeprecationInspection */
        $originDimensionSpacePoint = OriginDimensionSpacePoint::fromLegacyDimensionArray($dimensionArray);

        if ($originDimensionSpacePoint->coordinates === []) {
            // the old CR had a special case implemented: in case a node was not found in the expected dimension,
            // it was checked whether it is found in the empty dimension - and if so, this one was used.
            //
            // We need to replicate this logic here.
            //
            // Assumption: a node with empty coordinates comes AFTER the same node with coordinates.
            // This is implemented in {@see NodeDataLoader.}
            //
            // If the dimensions of the node we want to import are empty,
            // - we iterate through ALL possible dimensions (because the node in empty dimension might shine through
            //   in all dimensions).
            // - we check if we have seen a node already in the target dimension (if yes, we can ignore the empty-dimension node)
            // - if we haven't seen a node in the target dimension, we can assume it does not exist (see "assumption" above),
            //   and then create the node in the currently-iterated dimension.
            foreach ($this->interDimensionalVariationGraph->getDimensionSpacePoints() as $dimensionSpacePoint) {
                $originDimensionSpacePoint = OriginDimensionSpacePoint::fromDimensionSpacePoint($dimensionSpacePoint);
                if (!$this->visitedNodes->alreadyVisitedOriginDimensionSpacePoints($nodeAggregateId)->contains($originDimensionSpacePoint)) {
                    $this->processNodeDataWithoutFallbackToEmptyDimension($context, $nodeAggregateId, $originDimensionSpacePoint, $nodeDataRow);
                }
            }
        } else {
            $this->processNodeDataWithoutFallbackToEmptyDimension($context, $nodeAggregateId, $originDimensionSpacePoint, $nodeDataRow);
        }
    }


    /**
     * @param OriginDimensionSpacePoint $originDimensionSpacePoint
     * @param NodeAggregateId $nodeAggregateId
     * @param array<string, mixed> $nodeDataRow
     * @return NodeName[]|void
     */
    public function processNodeDataWithoutFallbackToEmptyDimension(ProcessingContext $context, NodeAggregateId $nodeAggregateId, OriginDimensionSpacePoint $originDimensionSpacePoint, array $nodeDataRow)
    {
        $nodePath = NodePath::fromString(strtolower($nodeDataRow['path']));
        $parentNodeAggregate = $this->visitedNodes->findMostSpecificParentNodeInDimensionGraph($nodePath, $originDimensionSpacePoint, $this->interDimensionalVariationGraph);
        if ($parentNodeAggregate === null) {
            $context->dispatch(Severity::ERROR, "Failed to find parent node for node with id \"{$nodeAggregateId->value}\" and dimensions: {$originDimensionSpacePoint->toJson()}. Please ensure that the new content repository has a valid content dimension configuration. Also note that the old CR can sometimes have orphaned nodes.");
            return;
        }
        $pathParts = $nodePath->getParts();
        $nodeName = end($pathParts);
        assert($nodeName !== false);
        $nodeTypeName = NodeTypeName::fromString($nodeDataRow['nodetype']);

        $nodeType = $this->nodeTypeManager->getNodeType($nodeTypeName);

        $isSiteNode = $nodeDataRow['parentpath'] === '/sites';

        if (!$nodeType) {
            $context->dispatch(Severity::ERROR, "The node type \"{$nodeTypeName->value}\" is not available. Node: \"{$nodeDataRow['identifier']}\"");
            return;
        }

        if ($isSiteNode && !$nodeType->isOfType(NodeTypeNameFactory::NAME_SITE)) {
            $declaredSuperTypes = array_keys($nodeType->getDeclaredSuperTypes());
            throw new MigrationException(sprintf('The site node "%s" (type: "%s") must be of type "%s". Currently declared super types: "%s"', $nodeDataRow['identifier'], $nodeTypeName->value, NodeTypeNameFactory::NAME_SITE, join(',', $declaredSuperTypes)), 1695801620);
        }

        $serializedPropertyValuesAndReferences = $this->extractPropertyValuesAndReferences($context, $nodeDataRow, $nodeType);

        $claimedDimensionSpacePoints = $this->resolveCoverageClaim($nodeAggregateId, $originDimensionSpacePoint);

        if ($this->isAutoCreatedChildNode($parentNodeAggregate->nodeTypeName, $nodeName) && !$this->visitedNodes->containsNodeAggregate($nodeAggregateId)) {
            // Create tethered node if the node was not found before.
            // If the node was already visited, we want to create a node variant (and keep the tethering status)
            $this->exportEvent(
                new NodeAggregateWithNodeWasCreated(
                    $this->workspaceName,
                    $this->contentStreamId,
                    $nodeAggregateId,
                    $nodeTypeName,
                    $originDimensionSpacePoint,
                    InterdimensionalSiblings::fromDimensionSpacePointSetWithoutSucceedingSiblings($claimedDimensionSpacePoints),
                    $parentNodeAggregate->nodeAggregateId,
                    $nodeName,
                    $serializedPropertyValuesAndReferences->serializedPropertyValues,
                    NodeAggregateClassification::CLASSIFICATION_TETHERED,
                    $serializedPropertyValuesAndReferences->references,
                )
            );
        } elseif ($this->visitedNodes->containsNodeAggregate($nodeAggregateId)) {
            // Create node variant, BOTH for tethered and regular nodes
            $this->createNodeVariant($nodeAggregateId, $originDimensionSpacePoint, $claimedDimensionSpacePoints, $serializedPropertyValuesAndReferences, $parentNodeAggregate);
        } else {
            // create node aggregate
            $this->exportEvent(
                new NodeAggregateWithNodeWasCreated(
                    $this->workspaceName,
                    $this->contentStreamId,
                    $nodeAggregateId,
                    $nodeTypeName,
                    $originDimensionSpacePoint,
                    InterdimensionalSiblings::fromDimensionSpacePointSetWithoutSucceedingSiblings($claimedDimensionSpacePoints),
                    $parentNodeAggregate->nodeAggregateId,
                    $nodeName,
                    $serializedPropertyValuesAndReferences->serializedPropertyValues,
                    NodeAggregateClassification::CLASSIFICATION_REGULAR,
                    $serializedPropertyValuesAndReferences->references,
                )
            );
        }
        // nodes are hidden via SubtreeWasTagged event
        if ($this->isNodeHidden($nodeDataRow)) {
            // The event is built and exported at the end of the export (see run()), when all variants of the node
            // aggregate are known, so the tag only affects the dimension space points this variant still covers then
            $this->hiddenNodeVariants[] = new HiddenNodeVariant($nodeAggregateId, $originDimensionSpacePoint);
        }

        if (!$serializedPropertyValuesAndReferences->references->isEmpty()) {
            $this->nodeReferencesWereSetEvents[] = new NodeReferencesWereSet($this->workspaceName, $this->contentStreamId, $nodeAggregateId, new OriginDimensionSpacePointSet([$originDimensionSpacePoint]), $serializedPropertyValuesAndReferences->references);
        }

        $this->visitedNodes->add($nodeAggregateId, new DimensionSpacePointSet([$originDimensionSpacePoint->toDimensionSpacePoint()]), $nodeTypeName, $nodePath, $parentNodeAggregate->nodeAggregateId, $serializedPropertyValuesAndReferences->serializedPropertyValues->getPropertyNames(), $claimedDimensionSpacePoints);
    }

    /**
     * @param array<string, mixed> $nodeDataRow
     */
    public function extractPropertyValuesAndReferences(ProcessingContext $context, array $nodeDataRow, NodeType $nodeType): SerializedPropertyValuesAndReferences
    {
        $properties = [];
        $references = [];

        // Note: We use a PostgreSQL platform because the implementation is forward-compatible, @see JsonArrayType::convertToPHPValue()
        try {
            $decodedProperties = (new JsonArrayType())->convertToPHPValue($nodeDataRow['properties'], new PostgreSQLPlatform());
        } catch (ConversionException $exception) {
            throw new MigrationException(sprintf('Failed to decode properties %s of node "%s" (type: "%s"): %s', json_encode($nodeDataRow['properties']), $nodeDataRow['identifier'], $nodeType->name->value, $exception->getMessage()), 1695391558, $exception);
        }
        if (!is_array($decodedProperties)) {
            throw new MigrationException(sprintf('Failed to decode properties %s of node "%s" (type: "%s")', json_encode($nodeDataRow['properties']), $nodeDataRow['identifier'], $nodeType->name->value), 1656057035);
        }

        foreach ($decodedProperties as $propertyName => $propertyValue) {
            if ($nodeType->hasReference($propertyName)) {
                if (!empty($propertyValue)) {
                    if (!is_array($propertyValue)) {
                        $propertyValue = [$propertyValue];
                    }
                    $references[] = SerializedNodeReferencesForName::fromTargets(
                        ReferenceName::fromString($propertyName),
                        NodeAggregateIds::fromArray($propertyValue)
                    );
                }
                continue;
            }

            if (!$nodeType->hasProperty($propertyName)) {
                $context->dispatch(Severity::WARNING, "Skipped node data processing for the property \"{$propertyName}\". The property name is not part of the NodeType schema for the NodeType \"{$nodeType->name->value}\". (Node: {$nodeDataRow['identifier']})");
                continue;
            }
            $type = $nodeType->getPropertyType($propertyName);
            // In the old `Node`, we call the property mapper to convert the returned properties from NodeData;
            // so we need to do the same here.
            try {
                // Special case for empty values (as this can break the property mapper)
                if ($propertyValue === '' || $propertyValue === null) {
                    $properties[$propertyName] = null;
                } else {
                    $properties[$propertyName] = $this->propertyMapper->convert($propertyValue, $type);
                }
            } catch (\Exception $e) {
                throw new MigrationException(sprintf('Failed to convert property "%s" of type "%s" (Node: %s): %s', $propertyName, $type, $nodeDataRow['identifier'], $e->getMessage()), 1655912878, $e);
            }
        }

        // hiddenInIndex is stored as separate column in the nodedata table, but we need it as property
        if ($nodeDataRow['hiddeninindex']) {
            $properties['hiddenInMenu'] = true;
        }

        if ($nodeType->isOfType(NodeTypeName::fromString('Neos.TimeableNodeVisibility:Timeable'))) {
            // hiddenbeforedatetime is stored as separate column in the nodedata table, but we need it as property
            if ($nodeDataRow['hiddenbeforedatetime']) {
                $properties['enableAfterDateTime'] = $nodeDataRow['hiddenbeforedatetime'];
            }
            // hiddenafterdatetime is stored as separate column in the nodedata table, but we need it as property
            if ($nodeDataRow['hiddenafterdatetime']) {
                $properties['disableAfterDateTime'] = $nodeDataRow['hiddenafterdatetime'];
            }
        } else {
            if ($nodeDataRow['hiddenbeforedatetime'] || $nodeDataRow['hiddenafterdatetime']) {
                $context->dispatch(Severity::WARNING, 'Skipped the migration of your "hiddenBeforeDateTime" and "hiddenAfterDateTime" properties as your target NodeTypes do not inherit "Neos.TimeableNodeVisibility:Timeable". Please install neos/timeable-node-visibility, if you want to migrate them.');
            }
        }

        return new SerializedPropertyValuesAndReferences($this->propertyConverter->serializePropertyValues(PropertyValuesToWrite::fromArray($properties)->withoutUnsets(), $nodeType), SerializedNodeReferences::fromArray($references));
    }

    /**
     * Produces a node variant creation event (NodeSpecializationVariantWasCreated, NodeGeneralizationVariantWasCreated or NodePeerVariantWasCreated) and the corresponding NodePropertiesWereSet event
     * if another variant of the specified node has been processed already.
     *
     * NOTE: We prioritize specializations/generalizations over peer variants ("ch" creates a specialization variant of "de" rather than a peer of "en" if both has been seen before).
     * For that reason we loop over all previously visited dimension space points until we encounter a specialization/generalization. Otherwise, the last NodePeerVariantWasCreated will be used
     */
    private function createNodeVariant(NodeAggregateId $nodeAggregateId, OriginDimensionSpacePoint $originDimensionSpacePoint, DimensionSpacePointSet $coveredDimensionSpacePoints, SerializedPropertyValuesAndReferences $serializedPropertyValuesAndReferences, VisitedNodeAggregate $parentNodeAggregate): void
    {
        $alreadyVisitedOriginDimensionSpacePoints = $this->visitedNodes->alreadyVisitedOriginDimensionSpacePoints($nodeAggregateId);
        $variantCreatedEvent = null;
        $variantSourceOriginDimensionSpacePoint = null;
        foreach ($alreadyVisitedOriginDimensionSpacePoints as $alreadyVisitedOriginDimensionSpacePoint) {
            $variantType = $this->interDimensionalVariationGraph->getVariantType($originDimensionSpacePoint->toDimensionSpacePoint(), $alreadyVisitedOriginDimensionSpacePoint->toDimensionSpacePoint());
            $variantCreatedEvent = match ($variantType) {
                VariantType::TYPE_SPECIALIZATION => new NodeSpecializationVariantWasCreated(
                    $this->workspaceName,
                    $this->contentStreamId,
                    $nodeAggregateId,
                    $alreadyVisitedOriginDimensionSpacePoint,
                    $originDimensionSpacePoint,
                    InterdimensionalSiblings::fromDimensionSpacePointSetWithoutSucceedingSiblings(
                        $coveredDimensionSpacePoints
                    )
                ),
                VariantType::TYPE_GENERALIZATION => new NodeGeneralizationVariantWasCreated(
                    $this->workspaceName,
                    $this->contentStreamId,
                    $nodeAggregateId,
                    $alreadyVisitedOriginDimensionSpacePoint,
                    $originDimensionSpacePoint,
                    InterdimensionalSiblings::fromDimensionSpacePointSetWithoutSucceedingSiblings(
                        $coveredDimensionSpacePoints,
                    )
                ),
                VariantType::TYPE_PEER => new NodePeerVariantWasCreated(
                    $this->workspaceName,
                    $this->contentStreamId,
                    $nodeAggregateId,
                    $alreadyVisitedOriginDimensionSpacePoint,
                    $originDimensionSpacePoint,
                    InterdimensionalSiblings::fromDimensionSpacePointSetWithoutSucceedingSiblings(
                        $coveredDimensionSpacePoints,
                    ),
                ),
                VariantType::TYPE_SAME => null,
            };
            $variantSourceOriginDimensionSpacePoint = $alreadyVisitedOriginDimensionSpacePoint;
            if ($variantCreatedEvent instanceof NodeSpecializationVariantWasCreated || $variantCreatedEvent instanceof NodeGeneralizationVariantWasCreated) {
                break;
            }
        }
        if ($variantCreatedEvent === null) {
            throw new MigrationException(sprintf('Node "%s" for dimension %s was already created previously', $nodeAggregateId->value, $originDimensionSpacePoint->toJson()), 1656057201);
        }
        $this->exportEvent($variantCreatedEvent);

        $sourceVariant = $variantSourceOriginDimensionSpacePoint !== null
            ? $this->visitedNodes->getByNodeAggregateId($nodeAggregateId)->getVariant($variantSourceOriginDimensionSpacePoint)
            : null;

        // the variant event copied the full property set of its source dimension. unset every property this
        // dimension's node data row does not set, so a copied-over value does not surface where the row left
        // the property empty or did not carry it at all.
        $ownPropertyNames = $serializedPropertyValuesAndReferences->serializedPropertyValues->getPropertyNames();
        $copiedPropertyNames = $sourceVariant?->propertyNames ?? PropertyNames::createEmpty();
        $propertiesToUnset = $copiedPropertyNames->getDifference($ownPropertyNames);
        if ($serializedPropertyValuesAndReferences->serializedPropertyValues->count() > 0
            || !$propertiesToUnset->isEmpty()
        ) {
            $this->exportEvent(
                new NodePropertiesWereSet(
                    $this->workspaceName,
                    $this->contentStreamId,
                    $nodeAggregateId,
                    $originDimensionSpacePoint,
                    $coveredDimensionSpacePoints,
                    $serializedPropertyValuesAndReferences->serializedPropertyValues,
                    $propertiesToUnset
                )
            );
        }

        // TODO: We should also set references here, shouldn't we?

        // When we specialize/generalize, we create a node variant at exactly the same tree location as the source node
        // If the parent node aggregate id differs, we need to move the just created variant to the new location
        if (
            $sourceVariant !== null &&
            !$parentNodeAggregate->nodeAggregateId->equals($sourceVariant->parentNodeAggregateId)
        ) {
            $this->exportEvent(new NodeAggregateWasMoved(
                $this->workspaceName,
                $this->contentStreamId,
                $nodeAggregateId,
                $parentNodeAggregate->nodeAggregateId,
                new InterdimensionalSiblings(
                    new InterdimensionalSibling(
                        $originDimensionSpacePoint->toDimensionSpacePoint(),
                        null
                    )
                )
            ));
        }
    }

    /**
     * Resolves the dimension space points a new variant of the node aggregate in the given origin claims for
     * itself, i.e. the coverage of the exported creation/variation event.
     *
     * This replicates {@see \Neos\ContentRepository\Core\Feature\Common\NodeVariationInternals::calculateEffectiveVisibility()}: the variant covers the
     * specialization set of its origin, except dimension space points already covered by a nearer variant, i.e.
     * by a previously visited origin that is itself a specialization of the new origin (including that origin's
     * own specializations). Dimension space points that fall back to a nearer origin therefore stay with it, no
     * matter in which order the node data rows are processed.
     */
    private function resolveCoverageClaim(NodeAggregateId $nodeAggregateId, OriginDimensionSpacePoint $originDimensionSpacePoint): DimensionSpacePointSet
    {
        $specializations = $this->interDimensionalVariationGraph->getIndexedSpecializations($originDimensionSpacePoint->toDimensionSpacePoint());
        $excludedSet = new DimensionSpacePointSet([]);
        foreach ($this->visitedNodes->alreadyVisitedOriginDimensionSpacePoints($nodeAggregateId) as $alreadyVisitedOrigin) {
            if ($specializations->contains($alreadyVisitedOrigin->toDimensionSpacePoint())) {
                $excludedSet = $excludedSet->getUnion($this->interDimensionalVariationGraph->getSpecializationSet($alreadyVisitedOrigin->toDimensionSpacePoint()));
            }
        }
        return $this->interDimensionalVariationGraph->getSpecializationSet(
            $originDimensionSpacePoint->toDimensionSpacePoint(),
            true,
            $excludedSet
        );
    }

    private function isAutoCreatedChildNode(NodeTypeName $parentNodeTypeName, NodeName $nodeName): bool
    {
        $nodeTypeOfParent = $this->nodeTypeManager->getNodeType($parentNodeTypeName);
        if (!$nodeTypeOfParent) {
            return false;
        }
        return $nodeTypeOfParent->tetheredNodeTypeDefinitions->contain($nodeName);
    }

    /**
     * Determines actual hidden state based on "hidden", "hiddenafterdatetime" and "hiddenbeforedatetime"
     *
     * @param array<string, mixed> $nodeDataRow
     */
    private function isNodeHidden(array $nodeDataRow): bool
    {
        // Already hidden
        if ($nodeDataRow['hidden']) {
            return true;
        }

        $now = new \DateTimeImmutable();
        $hiddenAfterDateTime = $nodeDataRow['hiddenafterdatetime'] ? new \DateTimeImmutable($nodeDataRow['hiddenafterdatetime']) : null;
        $hiddenBeforeDateTime = $nodeDataRow['hiddenbeforedatetime'] ? new \DateTimeImmutable($nodeDataRow['hiddenbeforedatetime']) : null;

        // Hidden after a date time, without getting already re-enabled by hidden before date time - afterward
        if (
            $hiddenAfterDateTime != null
            && $hiddenAfterDateTime < $now
            && (
                $hiddenBeforeDateTime == null
                || $hiddenBeforeDateTime > $now
                || $hiddenBeforeDateTime <= $hiddenAfterDateTime
            )
        ) {
            return true;
        }

        // Hidden before a date time, without getting enabled by hidden after date time - before
        if (
            $hiddenBeforeDateTime != null
            && $hiddenBeforeDateTime > $now
            && (
                $hiddenAfterDateTime == null
                || $hiddenAfterDateTime > $hiddenBeforeDateTime
            )
        ) {
            return true;
        }

        return false;

    }

    private function isRootNodePath(string $path): bool
    {
        return strpos($path, '/') === 0 && strpos($path, '/', 1) === false;
    }
}
