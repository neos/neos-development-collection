<?php

declare(strict_types=1);

namespace Neos\ContentRepository\Core\Feature\Common;

/*
 * This file is part of the Neos.ContentRepository package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePointSet;
use Neos\ContentRepository\Core\DimensionSpace\VariantType;
use Neos\ContentRepository\Core\EventStore\EventInterface;
use Neos\ContentRepository\Core\EventStore\Events;
use Neos\ContentRepository\Core\Feature\NodeCreation\Dto\NodeAggregateIdsByNodePaths;
use Neos\ContentRepository\Core\Feature\NodeCreation\Event\NodeAggregateWithNodeWasCreated;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\SerializedPropertyValues;
use Neos\ContentRepository\Core\Feature\NodeModification\Event\NodePropertiesWereSet;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\SerializedNodeReferences;
use Neos\ContentRepository\Core\Feature\NodeRemoval\Event\NodeAggregateWasRemoved;
use Neos\ContentRepository\Core\Feature\NodeTypeChange\Dto\NodeAggregateTypeChangeChildConstraintConflictResolutionMarkWithTagStrategy;
use Neos\ContentRepository\Core\Feature\NodeTypeChange\Dto\NodeAggregateTypeChangeChildConstraintConflictResolutionStrategy;
use Neos\ContentRepository\Core\Feature\NodeTypeChange\Event\NodeAggregateTypeWasChanged;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodeGeneralizationVariantWasCreated;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodePeerVariantWasCreated;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodeSpecializationVariantWasCreated;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Event\SubtreeWasTagged;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyConverter;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\NodeType\TetheredNodeTypeDefinition;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentGraphInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\CoverageByOrigin;
use Neos\ContentRepository\Core\Projection\ContentGraph\NodeAggregate;
use Neos\ContentRepository\Core\Projection\ContentGraph\NodePath;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateClassification;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateIds;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyNames;

/**
 * @internal implementation details of command handlers
 */
trait TetheredNodeInternals
{
    use NodeVariationInternals;

    abstract protected function getPropertyConverter(): PropertyConverter;

    abstract protected function createEventsForVariations(
        TargetLocationInSubgraph $targetLocation,
        ContentGraphInterface $contentGraph,
        OriginDimensionSpacePoint $sourceOrigin,
        OriginDimensionSpacePoint $targetOrigin,
        NodeAggregate $nodeAggregate,
        ?NodeAggregate $parentNodeAggregateForCoverageFilter,
    ): Events;

    /**
     * This is the remediation action for non-existing tethered nodes.
     * It handles two cases:
     * - there is no tethered node IN ANY DimensionSpacePoint -> we can simply create it
     * - there is a tethered node already in some DimensionSpacePoint
     *   -> we need to specialize/generalize/... the other Tethered Node.
     * @throws \Exception
     */
    protected function createEventsForMissingTetheredNode(
        ContentGraphInterface $contentGraph,
        NodeAggregateId $parentNodeAggregateId,
        NodeTypeName $parentNodeTypeName,
        DimensionSpacePointSet $parentNodeAggregateCoverageByOccupant,
        OriginDimensionSpacePoint $originDimensionSpacePoint,
        TetheredNodeTypeDefinition $tetheredNodeTypeDefinition,
        ?NodeAggregateId $tetheredNodeAggregateId
    ): Events {
        $tetheredNodeAggregateId ??= NodeAggregateId::create();

        $childNodeAggregate = $contentGraph->findChildNodeAggregateByName(
            $parentNodeAggregateId,
            $tetheredNodeTypeDefinition->name
        );

        $expectedTetheredNodeType = $this->nodeTypeManager->getNodeType($tetheredNodeTypeDefinition->nodeTypeName);
        $defaultProperties = $expectedTetheredNodeType
            ? SerializedPropertyValues::defaultFromNodeType($expectedTetheredNodeType, $this->getPropertyConverter(), $this->clock)
            : SerializedPropertyValues::createEmpty();

        if ($childNodeAggregate === null) {
            // there is no tethered child node aggregate yet; let's create it!
            $nodeType = $this->nodeTypeManager->getNodeType($parentNodeTypeName);
            if ($nodeType?->isOfType(NodeTypeName::ROOT_NODE_TYPE_NAME)) {
                $eventsArray = [];
                // we create in one origin DSP and vary in the others
                $creationOriginDimensionSpacePoint = null;
                foreach ($this->getInterDimensionalVariationGraph()->getRootGeneralizations() as $rootGeneralization) {
                    $rootGeneralizationOrigin = OriginDimensionSpacePoint::fromDimensionSpacePoint($rootGeneralization);
                    if ($creationOriginDimensionSpacePoint) {
                        $eventsArray[] = new NodePeerVariantWasCreated(
                            workspaceName: $contentGraph->getWorkspaceName(),
                            contentStreamId: $contentGraph->getContentStreamId(),
                            nodeAggregateId: $tetheredNodeAggregateId,
                            sourceOrigin: $creationOriginDimensionSpacePoint,
                            peerOrigin: $rootGeneralizationOrigin,
                            peerSucceedingSiblings: InterdimensionalSiblings::fromDimensionSpacePointSetWithoutSucceedingSiblings(
                                $this->getInterDimensionalVariationGraph()->getSpecializationSet($rootGeneralization),
                            ),
                            parentNodeAggregateId: $parentNodeAggregateId,
                        );
                    } else {
                        $eventsArray[] = new NodeAggregateWithNodeWasCreated(
                            workspaceName: $contentGraph->getWorkspaceName(),
                            contentStreamId: $contentGraph->getContentStreamId(),
                            nodeAggregateId: $tetheredNodeAggregateId,
                            nodeTypeName: $tetheredNodeTypeDefinition->nodeTypeName,
                            originDimensionSpacePoint: $rootGeneralizationOrigin,
                            succeedingSiblingsForCoverage: InterdimensionalSiblings::fromDimensionSpacePointSetWithoutSucceedingSiblings(
                                $this->getInterDimensionalVariationGraph()->getSpecializationSet($rootGeneralization)
                            ),
                            parentNodeAggregateId: $parentNodeAggregateId,
                            nodeName: $tetheredNodeTypeDefinition->name,
                            initialPropertyValues: $defaultProperties,
                            nodeAggregateClassification: NodeAggregateClassification::CLASSIFICATION_TETHERED,
                            nodeReferences: SerializedNodeReferences::createEmpty(),
                        );
                        $creationOriginDimensionSpacePoint = $rootGeneralizationOrigin;
                    }
                }
                $events = Events::fromArray($eventsArray);
            } else {
                $events = Events::with(
                    new NodeAggregateWithNodeWasCreated(
                        workspaceName: $contentGraph->getWorkspaceName(),
                        contentStreamId: $contentGraph->getContentStreamId(),
                        nodeAggregateId: $tetheredNodeAggregateId,
                        nodeTypeName: $tetheredNodeTypeDefinition->nodeTypeName,
                        originDimensionSpacePoint: $originDimensionSpacePoint,
                        succeedingSiblingsForCoverage: InterdimensionalSiblings::fromDimensionSpacePointSetWithoutSucceedingSiblings(
                            $parentNodeAggregateCoverageByOccupant
                        ),
                        parentNodeAggregateId: $parentNodeAggregateId,
                        nodeName: $tetheredNodeTypeDefinition->name,
                        initialPropertyValues: $defaultProperties,
                        nodeAggregateClassification: NodeAggregateClassification::CLASSIFICATION_TETHERED,
                        nodeReferences: SerializedNodeReferences::createEmpty(),
                    )
                );
            }

            $tetheredNodeType = $this->nodeTypeManager->getNodeType($tetheredNodeTypeDefinition->nodeTypeName);
            foreach ($tetheredNodeType?->tetheredNodeTypeDefinitions ?? [] as $tetheredChildNodeTypeDefinition) {
                $events = $events->withAppendedEvents($this->createEventsForMissingTetheredNode(
                    contentGraph: $contentGraph,
                    parentNodeAggregateId: $tetheredNodeAggregateId,
                    parentNodeTypeName: $tetheredNodeTypeDefinition->nodeTypeName,
                    parentNodeAggregateCoverageByOccupant: $parentNodeAggregateCoverageByOccupant, // stays the same for all newly created tethered descendants
                    originDimensionSpacePoint: $originDimensionSpacePoint,
                    tetheredNodeTypeDefinition: $tetheredChildNodeTypeDefinition,
                    tetheredNodeAggregateId: NodeAggregateId::create(),
                ));
            }
            return $events;
        }
        if (!$childNodeAggregate->classification->isTethered()) {
            throw new \RuntimeException(
                'TODO: We found a child node aggregate through the given node path; but it is not tethered.'
                    . ' We do not support re-tethering yet'
                    . ' (as this case should happen very rarely as far as we think).',
                1711897665
            );
        }

        $occupiedDimensionSpacePoints = $childNodeAggregate->occupiedDimensionSpacePoints->getPoints();
        assert($occupiedDimensionSpacePoints !== []);
        $arbitraryOccupiedDimensionSpacePoint = array_shift($occupiedDimensionSpacePoints);

        return $this->createEventsForVariations(
            targetLocation: TargetLocationInSubgraph::createForTetheredChildNodeAggregate(
                parentNodeAggregateId: $parentNodeAggregateId,
                tetheredChildNodeAggregateId: $tetheredNodeAggregateId,
                sourceSubgraph: $contentGraph->getSubgraph(
                    $arbitraryOccupiedDimensionSpacePoint->toDimensionSpacePoint(),
                    VisibilityConstraints::createEmpty(),
                ),
            ),
            contentGraph: $contentGraph,
            sourceOrigin: $arbitraryOccupiedDimensionSpacePoint,
            targetOrigin: $originDimensionSpacePoint,
            nodeAggregate: $childNodeAggregate,
            parentNodeAggregateForCoverageFilter: null,
        );
    }

    /**
     * @return array<EventInterface>
     */
    protected function createEventsForMissingTetheredNodeAggregate(
        ContentGraphInterface $contentGraph,
        TetheredNodeTypeDefinition $tetheredNodeTypeDefinition,
        OriginDimensionSpacePointSet $affectedOriginDimensionSpacePoints,
        CoverageByOrigin $coverageByOrigin,
        NodeAggregateId $parentNodeAggregateId,
        ?NodeAggregateId $succeedingSiblingNodeAggregateId,
        NodeAggregateIdsByNodePaths $nodeAggregateIdsByNodePaths,
        NodePath $currentNodePath,
    ): array {
        $events = [];
        $tetheredNodeType = $this->requireNodeType($tetheredNodeTypeDefinition->nodeTypeName);
        $nodeAggregateId = $nodeAggregateIdsByNodePaths->getNodeAggregateId($currentNodePath) ?? NodeAggregateId::create();
        $defaultValues = SerializedPropertyValues::defaultFromNodeType(
            $tetheredNodeType,
            $this->getPropertyConverter(),
            $this->clock
        );

        // NodeTypeChange is not allowed on root, thus we don't handle the empty dimension case
        $orderedAffectedOriginDimensionSpacePoints = $this->requireOrderedOriginDimensionSpacePoints($affectedOriginDimensionSpacePoints);
        $creationOrigin = null;
        foreach ($orderedAffectedOriginDimensionSpacePoints as $originDimensionSpacePoint) {
            $coverage = $coverageByOrigin->getCoverage($originDimensionSpacePoint);
            if (!$coverage) {
                throw new \RuntimeException('Missing coverage for origin dimension space point ' . \json_encode($originDimensionSpacePoint));
            }
            $interdimensionalSiblings = InterdimensionalSiblings::fromDimensionSpacePointSetWithSingleSucceedingSiblings(
                $coverage,
                $succeedingSiblingNodeAggregateId,
            );
            $events[] = $creationOrigin
                ? (match (
                    $this->interDimensionalVariationGraph->getVariantType(
                        $originDimensionSpacePoint->toDimensionSpacePoint(),
                        $creationOrigin->toDimensionSpacePoint(),
                    )
                ) {
                    VariantType::TYPE_SPECIALIZATION => new NodeSpecializationVariantWasCreated(
                        workspaceName: $contentGraph->getWorkspaceName(),
                        contentStreamId: $contentGraph->getContentStreamId(),
                        nodeAggregateId: $nodeAggregateId,
                        sourceOrigin: $creationOrigin,
                        specializationOrigin: $originDimensionSpacePoint,
                        specializationSiblings: $interdimensionalSiblings,
                        parentNodeAggregateId: $parentNodeAggregateId,
                    ),
                    VariantType::TYPE_GENERALIZATION => new NodeGeneralizationVariantWasCreated(
                        workspaceName: $contentGraph->getWorkspaceName(),
                        contentStreamId: $contentGraph->getContentStreamId(),
                        nodeAggregateId: $nodeAggregateId,
                        sourceOrigin: $creationOrigin,
                        generalizationOrigin: $originDimensionSpacePoint,
                        variantSucceedingSiblings: $interdimensionalSiblings,
                        parentNodeAggregateId: $parentNodeAggregateId,
                    ),
                    default => new NodePeerVariantWasCreated(
                        workspaceName: $contentGraph->getWorkspaceName(),
                        contentStreamId: $contentGraph->getContentStreamId(),
                        nodeAggregateId: $nodeAggregateId,
                        sourceOrigin: $creationOrigin,
                        peerOrigin: $originDimensionSpacePoint,
                        peerSucceedingSiblings: $interdimensionalSiblings,
                        parentNodeAggregateId: $parentNodeAggregateId,
                    ),
                })
                : new NodeAggregateWithNodeWasCreated(
                    $contentGraph->getWorkspaceName(),
                    $contentGraph->getContentStreamId(),
                    $nodeAggregateId,
                    $tetheredNodeTypeDefinition->nodeTypeName,
                    $originDimensionSpacePoint,
                    $interdimensionalSiblings,
                    $parentNodeAggregateId,
                    $tetheredNodeTypeDefinition->name,
                    $defaultValues,
                    NodeAggregateClassification::CLASSIFICATION_TETHERED,
                    SerializedNodeReferences::createEmpty(),
                );

            $creationOrigin ??= $originDimensionSpacePoint;
        }

        foreach ($tetheredNodeType->tetheredNodeTypeDefinitions as $childTetheredNodeTypeDefinition) {
            $events = array_merge(
                $events,
                $this->createEventsForMissingTetheredNodeAggregate(
                    $contentGraph,
                    $childTetheredNodeTypeDefinition,
                    $affectedOriginDimensionSpacePoints,
                    $coverageByOrigin,
                    $nodeAggregateId,
                    null,
                    $nodeAggregateIdsByNodePaths,
                    $currentNodePath->appendPathSegment($childTetheredNodeTypeDefinition->name),
                )
            );
        }

        return $events;
    }

    protected function createEventsForWronglyTypedNodeAggregate(
        ContentGraphInterface $contentGraph,
        NodeAggregate $nodeAggregate,
        NodeTypeName $newNodeTypeName,
        NodeAggregateIdsByNodePaths $nodeAggregateIdsByNodePaths,
        NodePath $currentNodePath,
        NodeAggregateTypeChangeChildConstraintConflictResolutionStrategy|NodeAggregateTypeChangeChildConstraintConflictResolutionMarkWithTagStrategy $conflictResolutionStrategy,
        NodeAggregateIds $alreadyRemovedNodeAggregateIds,
    ): Events {
        $events = [];

        $tetheredNodeType = $this->requireNodeType($newNodeTypeName);

        $events[] = new NodeAggregateTypeWasChanged(
            $contentGraph->getWorkspaceName(),
            $contentGraph->getContentStreamId(),
            $nodeAggregate->nodeAggregateId,
            $newNodeTypeName,
        );

        # Handle property adjustments
        $orderedOccupiedDimensionSpacePoints = $this->requireOrderedOccupiedDimensionSpacePoints($nodeAggregate);
        foreach ($orderedOccupiedDimensionSpacePoints as $originDimensionSpacePoint) {
            $node = $nodeAggregate->getNodeByOccupiedDimensionSpacePoint($originDimensionSpacePoint);

            $presentPropertyKeys = array_keys(iterator_to_array($node->properties->serialized()));
            $complementaryPropertyValues = SerializedPropertyValues::defaultFromNodeType(
                $tetheredNodeType,
                $this->propertyConverter,
                $this->clock
            )
                ->unsetProperties(PropertyNames::fromArray($presentPropertyKeys));
            $obsoletePropertyNames = PropertyNames::fromArray(
                array_diff(
                    $presentPropertyKeys,
                    array_keys($tetheredNodeType->getProperties()),
                )
            );

            if (count($complementaryPropertyValues->values) > 0 || count($obsoletePropertyNames) > 0) {
                $events[] = new NodePropertiesWereSet(
                    $contentGraph->getWorkspaceName(),
                    $contentGraph->getContentStreamId(),
                    $nodeAggregate->nodeAggregateId,
                    $originDimensionSpacePoint,
                    $nodeAggregate->getCoverageByOccupant($originDimensionSpacePoint),
                    $complementaryPropertyValues,
                    $obsoletePropertyNames
                );
            }
        }

        // remove or tag disallowed nodes
        if ($conflictResolutionStrategy === NodeAggregateTypeChangeChildConstraintConflictResolutionStrategy::STRATEGY_DELETE) {
            $handleNode = fn (NodeAggregate $nodeAggregateToDelete, DimensionSpacePointSet $points) => new NodeAggregateWasRemoved(
                $contentGraph->getWorkspaceName(),
                $contentGraph->getContentStreamId(),
                $nodeAggregateToDelete->nodeAggregateId,
                $points,
            );

            array_push($events, ...$this->handleDisallowedNodesWhenChangingNodeType($contentGraph, $nodeAggregate, $tetheredNodeType, $alreadyRemovedNodeAggregateIds, $handleNode));
            array_push($events, ...$this->handleObsoleteTetheredNodesWhenChangingNodeType($contentGraph, $nodeAggregate, $tetheredNodeType, $alreadyRemovedNodeAggregateIds, $handleNode));
        } elseif ($conflictResolutionStrategy instanceof NodeAggregateTypeChangeChildConstraintConflictResolutionMarkWithTagStrategy) {
            $handleNode = fn (NodeAggregate $nodeAggregateToTag, DimensionSpacePointSet $points) => new SubtreeWasTagged(
                $contentGraph->getWorkspaceName(),
                $contentGraph->getContentStreamId(),
                $nodeAggregateToTag->nodeAggregateId,
                $points,
                $conflictResolutionStrategy->subtreeTag,
            );
            array_push($events, ...$this->handleDisallowedNodesWhenChangingNodeType($contentGraph, $nodeAggregate, $tetheredNodeType, $alreadyRemovedNodeAggregateIds, $handleNode));
            array_push($events, ...$this->handleObsoleteTetheredNodesWhenChangingNodeType($contentGraph, $nodeAggregate, $tetheredNodeType, $alreadyRemovedNodeAggregateIds, $handleNode));
        }

        # Handle descendant nodes
        foreach ($tetheredNodeType->tetheredNodeTypeDefinitions as $childTetheredNodeTypeDefinition) {
            $tetheredChildNodeAggregate = $contentGraph->findChildNodeAggregateByName(
                $nodeAggregate->nodeAggregateId,
                $childTetheredNodeTypeDefinition->name
            );
            if ($tetheredChildNodeAggregate === null) {
                $events = array_merge(
                    $events,
                    $this->createEventsForMissingTetheredNodeAggregate(
                        $contentGraph,
                        $childTetheredNodeTypeDefinition,
                        $nodeAggregate->occupiedDimensionSpacePoints,
                        $nodeAggregate->coverageByOccupant,
                        $nodeAggregate->nodeAggregateId,
                        null,
                        $nodeAggregateIdsByNodePaths,
                        $currentNodePath->appendPathSegment($childTetheredNodeTypeDefinition->name),
                    )
                );
            } elseif (!$tetheredChildNodeAggregate->nodeTypeName->equals($childTetheredNodeTypeDefinition->nodeTypeName)) {
                $events = array_merge($events, iterator_to_array(
                    $this->createEventsForWronglyTypedNodeAggregate(
                        $contentGraph,
                        $tetheredChildNodeAggregate,
                        $childTetheredNodeTypeDefinition->nodeTypeName,
                        $nodeAggregateIdsByNodePaths,
                        $currentNodePath->appendPathSegment($childTetheredNodeTypeDefinition->name),
                        $conflictResolutionStrategy,
                        $alreadyRemovedNodeAggregateIds,
                    )
                ));
            }
        }

        return Events::fromArray($events);
    }
}
