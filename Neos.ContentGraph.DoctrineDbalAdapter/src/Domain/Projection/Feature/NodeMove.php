<?php

declare(strict_types=1);

namespace Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\Feature;

use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\ContentStreamLayers;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\HierarchyRelation;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\NodeRecord;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\Feature\Common\InterdimensionalSibling;
use Neos\ContentRepository\Core\Feature\Common\InterdimensionalSiblings;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;

/**
 * The NodeMove projection feature trait
 *
 * @internal
 */
trait NodeMove
{
    use SubtreeTagging;
    use SortPath;

    private function moveNodeAggregate(ContentStreamLayers $contentStreamLayers, NodeAggregateId $nodeAggregateId, ?NodeAggregateId $newParentNodeAggregateId, InterdimensionalSiblings $succeedingSiblingsForCoverage): void
    {
        foreach ($succeedingSiblingsForCoverage as $succeedingSiblingForCoverage) {
            $nodeToBeMoved = $this->projectionContentGraph->findNodeInAggregate(
                $contentStreamLayers,
                $nodeAggregateId,
                $succeedingSiblingForCoverage->dimensionSpacePoint
            );

            if (is_null($nodeToBeMoved)) {
                throw new \RuntimeException(sprintf('Failed to move node "%s" in sub graph %s@%s because it does not exist', $nodeAggregateId->value, $succeedingSiblingForCoverage->dimensionSpacePoint->toJson(), $contentStreamLayers->toDebugString()), 1716471638);
            }

            if ($newParentNodeAggregateId) {
                // also updates the subtree tags of the moved subtree if the effective tags change with the new parent
                $this->moveNodeBeneathParent(
                    $contentStreamLayers,
                    $nodeToBeMoved,
                    $newParentNodeAggregateId,
                    $succeedingSiblingForCoverage
                );
            } else {
                $this->moveNodeBeforeSucceedingSibling(
                    $contentStreamLayers,
                    $nodeToBeMoved,
                    $succeedingSiblingForCoverage,
                );
                // subtree tags stay the same if the parent doesn't change
            }
        }
    }

    /**
     * This helper is responsible for moving a single incoming HierarchyRelation of $nodeToBeMoved
     * to a new location without changing the parent. $succeedingSiblingForCoverage specifies
     * which incoming HierarchyRelation should be moved and where exactly.
     *
     * The move target is given as $succeedingSiblingNodeMoveTarget. This also specifies the new parent node.
     */
    private function moveNodeBeforeSucceedingSibling(
        ContentStreamLayers $contentStreamLayers,
        NodeRecord $nodeToBeMoved,
        InterdimensionalSibling $succeedingSiblingForCoverage,
    ): void {
        // find the single ingoing hierarchy relation which we want to move
        $ingoingHierarchyRelation = $this->findIngoingHierarchyRelationToBeMoved(
            $nodeToBeMoved,
            $contentStreamLayers,
            $succeedingSiblingForCoverage->dimensionSpacePoint
        );

        $newSucceedingSibling = null;
        if ($succeedingSiblingForCoverage->nodeAggregateId) {
            // find the new succeeding sibling NodeRecord; We need this record because we'll use its RelationAnchorPoint later.
            $newSucceedingSibling = $this->projectionContentGraph->findNodeInAggregate(
                $contentStreamLayers,
                $succeedingSiblingForCoverage->nodeAggregateId,
                $succeedingSiblingForCoverage->dimensionSpacePoint
            );
            if ($newSucceedingSibling === null) {
                throw new \RuntimeException(sprintf('Failed to move node "%s" in sub graph %s@%s because target succeeding sibling node "%s" is missing', $nodeToBeMoved->nodeAggregateId->value, $succeedingSiblingForCoverage->dimensionSpacePoint->toJson(), $contentStreamLayers->toDebugString(), $succeedingSiblingForCoverage->nodeAggregateId->value), 1716471881);
            }
        }

        // fetch...
        $sortPathResult = $this->determineRelationNodeSortPath(
            $ingoingHierarchyRelation->parentNodeAnchor,
            $newSucceedingSibling?->relationAnchorPoint,
            $contentStreamLayers,
            $succeedingSiblingForCoverage->dimensionSpacePoint
        );
        $newSortPath = $sortPathResult->nodeSortPath;

        if ($sortPathResult->rebalanced) {
            // After rebalancing we need to re-read the hierarchy relation
            $ingoingHierarchyRelation = $this->findIngoingHierarchyRelationToBeMoved(
                $nodeToBeMoved,
                $contentStreamLayers,
                $succeedingSiblingForCoverage->dimensionSpacePoint
            );
        }

        // ...and assign the new sortPath
        if ($contentStreamLayers->getWriteLayer()->equals($ingoingHierarchyRelation->contentStreamLayer)) {
            $ingoingHierarchyRelation->assignNewSortPath(
                $newSortPath,
                $this->dbal,
                $this->tableNames
            );
        } else {
            $copiedHierarchyRelation = $ingoingHierarchyRelation->with(
                contentStreamLayer: $contentStreamLayers->getWriteLayer(),
                sortPath: $newSortPath,
            );
            $copiedHierarchyRelation->addToDatabase(
                $this->dbal,
                $this->tableNames
            );
        }

        $this->moveDescendants(
            $contentStreamLayers,
            $succeedingSiblingForCoverage->dimensionSpacePoint,
            $ingoingHierarchyRelation->sortPath,
            $newSortPath
        );
    }

    /**
     * This helper is responsible for moving a single incoming HierarchyRelation of $nodeToBeMoved
     * to a new location including a change of parent. $succeedingSiblingForCoverage specifies
     * which incoming HierarchyRelation should be moved and where exactly.
     *
     * The move target is given as $parentNodeAggregateId and $succeedingSiblingForCoverage.
     * We always move beneath the parent before the succeeding sibling if given (or to the end)
     *
     * The subtree tags of the moved node and its descendants are adjusted to the new parent in the same statements,
     * {@see SubtreeTagging::determineTagSetIdMappingForMove()}
     */
    private function moveNodeBeneathParent(
        ContentStreamLayers $contentStreamLayers,
        NodeRecord $nodeToBeMoved,
        NodeAggregateId $parentNodeAggregateId,
        InterdimensionalSibling $succeedingSiblingForCoverage,
    ): void {
        // find the new parent NodeRecord; We need this record because we'll use its RelationAnchorPoints later.
        $newParent = $this->projectionContentGraph->findNodeInAggregate(
            $contentStreamLayers,
            $parentNodeAggregateId,
            $succeedingSiblingForCoverage->dimensionSpacePoint
        );
        if ($newParent === null) {
            throw new \RuntimeException(sprintf('Failed to move node "%s" in sub graph %s@%s because target parent node is missing', $nodeToBeMoved->nodeAggregateId->value, $succeedingSiblingForCoverage->dimensionSpacePoint->toJson(), $contentStreamLayers->toDebugString()), 1716471955);
        }

        $newSucceedingSibling = null;
        if ($succeedingSiblingForCoverage->nodeAggregateId) {
            // find the new succeeding sibling NodeRecord; We need this record because we'll use its RelationAnchorPoint later.
            $newSucceedingSibling = $this->projectionContentGraph->findNodeInAggregate(
                $contentStreamLayers,
                $succeedingSiblingForCoverage->nodeAggregateId,
                $succeedingSiblingForCoverage->dimensionSpacePoint
            );
            if ($newSucceedingSibling === null) {
                throw new \RuntimeException(sprintf('Failed to move node "%s" in sub graph %s@%s because target succeeding sibling node is missing', $nodeToBeMoved->nodeAggregateId->value, $succeedingSiblingForCoverage->dimensionSpacePoint->toJson(), $contentStreamLayers->toDebugString()), 1716471995);
            }
        }

        // assign new sortPath
        $newSortPath = $this->determineRelationNodeSortPath(
            $newParent->relationAnchorPoint,
            $newSucceedingSibling?->relationAnchorPoint,
            $contentStreamLayers,
            $succeedingSiblingForCoverage->dimensionSpacePoint
        )->nodeSortPath;

        // find the single ingoing hierarchy relation which we want to move after possible rebalancing of sort paths.
        $ingoingHierarchyRelation = $this->findIngoingHierarchyRelationToBeMoved(
            $nodeToBeMoved,
            $contentStreamLayers,
            $succeedingSiblingForCoverage->dimensionSpacePoint
        );

        // determine the subtree tag changes caused by the new parent
        $tagSetIdMapping = $this->determineTagSetIdMappingForMove(
            $ingoingHierarchyRelation->tagSetId,
            $this->tagSetIdForHierarchyRelation($contentStreamLayers, $newParent->relationAnchorPoint, $succeedingSiblingForCoverage->dimensionSpacePoint)
        );
        $newTagSetId = null;
        $descendantTagSetIds = [];
        $descendantTagSetIdMap = [];
        if ($tagSetIdMapping !== null) {
            [$mapTagSetId] = $tagSetIdMapping;
            $newTagSetId = $mapTagSetId($ingoingHierarchyRelation->tagSetId);
            // descendants are still found by the old sort path until they are moved
            $descendantTagSetIds = $this->distinctTagSetIdsInRange($contentStreamLayers, $succeedingSiblingForCoverage->dimensionSpacePoint, $ingoingHierarchyRelation->sortPath);
            $descendantTagSetIdMap = $this->buildTagSetIdMap($descendantTagSetIds, $mapTagSetId);
        }

        // this is the actual move
        if ($contentStreamLayers->getWriteLayer()->equals($ingoingHierarchyRelation->contentStreamLayer)) {
            $ingoingHierarchyRelation->assignNewParentNode(
                $newParent->relationAnchorPoint,
                $newSortPath,
                $this->dbal,
                $this->tableNames,
                $newTagSetId,
            );
        } else {
            $copiedHierarchyRelation = $ingoingHierarchyRelation->with(
                parentNodeAnchor: $newParent->relationAnchorPoint,
                contentStreamLayer: $contentStreamLayers->getWriteLayer(),
                sortPath: $newSortPath,
                tagSetId: $newTagSetId,
            );
            $copiedHierarchyRelation->addToDatabase(
                $this->dbal,
                $this->tableNames
            );
        }

        $this->moveDescendants(
            $contentStreamLayers,
            $succeedingSiblingForCoverage->dimensionSpacePoint,
            $ingoingHierarchyRelation->sortPath,
            $newSortPath,
            $descendantTagSetIdMap,
        );

        if ($tagSetIdMapping !== null) {
            [$mapTagSetId, $removedTags] = $tagSetIdMapping;
            if ($ingoingHierarchyRelation->sortPath->equals($newSortPath)) {
                // the sort path did not change, so the descendants were not moved and their tag sets not remapped yet
                $this->remapTagSetsInRange($contentStreamLayers, $succeedingSiblingForCoverage->dimensionSpacePoint, $newSortPath, $mapTagSetId, $descendantTagSetIds);
            }
            // the descendants now carry the mapped tag set ids; explicit tags are never changed by the mapping
            $remappedDescendantTagSetIds = array_values(array_unique(array_map(
                static fn (int $tagSetId) => $descendantTagSetIdMap[$tagSetId] ?? $tagSetId,
                $descendantTagSetIds
            )));
            foreach ($removedTags as $removedTag) {
                // only queries if a descendant carries the removed tag explicitly
                $this->restoreInheritedTagBelowExplicitlyTaggedDescendants($contentStreamLayers, $succeedingSiblingForCoverage->dimensionSpacePoint, $newSortPath, $removedTag, $remappedDescendantTagSetIds);
            }
        }
    }

    /**
     * Helper for the move methods.
     */
    private function findIngoingHierarchyRelationToBeMoved(
        NodeRecord $nodeToBeMoved,
        ContentStreamLayers $contentStreamLayers,
        DimensionSpacePoint $coveredDimensionSpacePointWhereMoveShouldHappen,
    ): HierarchyRelation {
        $restrictToSet = DimensionSpacePointSet::fromArray([$coveredDimensionSpacePointWhereMoveShouldHappen]);
        $ingoingHierarchyRelations = $this->projectionContentGraph->findIngoingHierarchyRelationsForNode(
            $nodeToBeMoved->relationAnchorPoint,
            $contentStreamLayers,
            $restrictToSet,
        );
        if (count($ingoingHierarchyRelations) !== 1) {
            // there should always be exactly one incoming relation in the given DimensionSpacePoint; everything
            // else would be a totally wrong behavior of findIngoingHierarchyRelationsForNode().
            throw new \RuntimeException(sprintf('Failed move node "%s" in sub graph %s@%s because ingoing source hierarchy relation is missing', $nodeToBeMoved->nodeAggregateId->value, $restrictToSet->toJson(), $contentStreamLayers->toDebugString()), 1716472138);
        }
        return reset($ingoingHierarchyRelations);
    }
}
