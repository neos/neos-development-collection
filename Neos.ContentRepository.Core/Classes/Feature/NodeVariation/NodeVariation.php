<?php

/*
 * This file is part of the Neos.ContentRepository.Core package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

declare(strict_types=1);

namespace Neos\ContentRepository\Core\Feature\NodeVariation;

use Neos\ContentRepository\Core\DimensionSpace\Exception\DimensionSpacePointNotFound;
use Neos\ContentRepository\Core\EventStore\EventsToPublish;
use Neos\ContentRepository\Core\Feature\Common\ConstraintChecks;
use Neos\ContentRepository\Core\Feature\Common\NodeVariationInternals;
use Neos\ContentRepository\Core\Feature\Common\TargetLocationInSubgraph;
use Neos\ContentRepository\Core\Feature\ContentStreamEventStreamName;
use Neos\ContentRepository\Core\Feature\NodeVariation\Command\CreateNodeVariant;
use Neos\ContentRepository\Core\Feature\NodeVariation\Exception\DimensionSpacePointIsAlreadyOccupied;
use Neos\ContentRepository\Core\Feature\RebaseableCommand;
use Neos\ContentRepository\Core\SharedModel\Exception\DimensionSpacePointIsNotYetOccupied;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateCurrentlyExists;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateDoesCurrentlyNotCoverDimensionSpacePoint;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateIsTethered;

/**
 * @internal implementation detail of Command Handlers
 */
trait NodeVariation
{
    use NodeVariationInternals;
    use ConstraintChecks;

    /**
     * @throws NodeAggregateCurrentlyExists
     * @throws DimensionSpacePointNotFound
     * @throws DimensionSpacePointIsNotYetOccupied
     * @throws DimensionSpacePointIsAlreadyOccupied
     * @throws NodeAggregateDoesCurrentlyNotCoverDimensionSpacePoint
     */
    private function handleCreateNodeVariant(
        CreateNodeVariant $command,
    ): EventsToPublish {
        $contentGraph = $this->commandHandlingDependencies->getContentGraph($command->workspaceName);
        $expectedVersion = $this->getExpectedVersionOfContentStream($contentGraph->getContentStreamId());
        $nodeAggregate = $this->requireProjectedNodeAggregate(
            $contentGraph,
            $command->nodeAggregateId
        );
        // we do this check first, because it gives a more meaningful error message on what you need to do.
        // we cannot use sentences with "." because the UI will only print the 1st sentence :/
        $this->requireNodeAggregateToNotBeRoot($nodeAggregate, 'and Root Node Aggregates cannot be varied; If this error happens, you most likely need to run a node migration "UpdateRootNodeAggregateDimensions" to update the root node dimensions.');
        $this->requireDimensionSpacePointToExist($command->sourceOrigin->toDimensionSpacePoint());
        $this->requireDimensionSpacePointToExist($command->targetOrigin->toDimensionSpacePoint());
        if ($nodeAggregate->classification->isTethered()) {
            // there should be only one parent node aggregate as the given one is tethered, but anyways
            foreach ($contentGraph->findParentNodeAggregates($nodeAggregate->nodeAggregateId) as $parentNodeAggregateForRootCheck) {
                if (!$parentNodeAggregateForRootCheck->classification->isRoot()) {
                    throw new NodeAggregateIsTethered(
                        'Node aggregate "' . $nodeAggregate->nodeAggregateId->value
                            . '" is classified as tethered and cannot be varied since its parent "' . $parentNodeAggregateForRootCheck->nodeAggregateId->value . '" is not root.',
                        1742295155
                    );
                }
            }
        }
        $this->requireNodeAggregateToOccupyDimensionSpacePoint($nodeAggregate, $command->sourceOrigin);
        $this->requireNodeAggregateToNotOccupyDimensionSpacePoint($nodeAggregate, $command->targetOrigin);

        if ($command->succeedingSiblingNodeAggregateId) {
            $this->requireProjectedNodeAggregate($contentGraph, $command->succeedingSiblingNodeAggregateId);
        }
        if ($command->precedingSiblingNodeAggregateId) {
            $this->requireProjectedNodeAggregate($contentGraph, $command->precedingSiblingNodeAggregateId);
        }
        if ($command->parentNodeAggregateId) {
            $parentNodeAggregate = $this->requireProjectedNodeAggregate($contentGraph, $command->parentNodeAggregateId);
            if ($command->succeedingSiblingNodeAggregateId) {
                $this->requireNodeAggregateToBeChild(
                    $contentGraph,
                    $command->succeedingSiblingNodeAggregateId,
                    $command->parentNodeAggregateId,
                    $command->targetOrigin->toDimensionSpacePoint(),
                );
            }
            if ($command->precedingSiblingNodeAggregateId) {
                $this->requireNodeAggregateToBeChild(
                    $contentGraph,
                    $command->precedingSiblingNodeAggregateId,
                    $command->parentNodeAggregateId,
                    $command->targetOrigin->toDimensionSpacePoint(),
                );
            }
            if ($nodeAggregate->nodeName) {
                $this->requireNodeNameToBeUncovered($contentGraph, $nodeAggregate->nodeName, $command->parentNodeAggregateId);
                $this->requireNodeTypeNotToDeclareTetheredChildNodeName($parentNodeAggregate->nodeTypeName, $nodeAggregate->nodeName);
            }
            $this->requireConstraintsImposedByAncestorsAreMet(
                $contentGraph,
                $this->requireNodeType($nodeAggregate->nodeTypeName),
                [$command->parentNodeAggregateId],
            );
        } else {
            $parentNodeAggregate = $this->requireProjectedParentNodeAggregate(
                $contentGraph,
                $command->nodeAggregateId,
                $command->sourceOrigin
            );
            if ($command->succeedingSiblingNodeAggregateId) {
                $this->requireNodeAggregateToBeSibling(
                    $contentGraph,
                    $command->nodeAggregateId,
                    $command->succeedingSiblingNodeAggregateId,
                    $command->sourceOrigin->toDimensionSpacePoint(),
                    $command->targetOrigin->toDimensionSpacePoint(),
                );
            }
            if ($command->precedingSiblingNodeAggregateId) {
                $this->requireNodeAggregateToBeSibling(
                    $contentGraph,
                    $command->nodeAggregateId,
                    $command->precedingSiblingNodeAggregateId,
                    $command->sourceOrigin->toDimensionSpacePoint(),
                    $command->targetOrigin->toDimensionSpacePoint(),
                );
            }
        }

        $this->requireNodeAggregateToCoverDimensionSpacePoint(
            $parentNodeAggregate,
            $command->targetOrigin->toDimensionSpacePoint()
        );
        $targetLocation = TargetLocationInSubgraph::createForVariation(
            nodeAggregateId: $command->nodeAggregateId,
            sourceDimensionSpacePoint: $command->sourceOrigin->toDimensionSpacePoint(),
            targetDimensionSpacePoint: $command->targetOrigin->toDimensionSpacePoint(),
            parentNodeAggregateId: $command->parentNodeAggregateId,
            succeedingSiblingNodeAggregateId: $command->succeedingSiblingNodeAggregateId,
            precedingSiblingNodeAggregateId: $command->precedingSiblingNodeAggregateId,
            contentGraph: $contentGraph,
        );

        $events = $this->createEventsForVariations(
            targetLocation: $targetLocation,
            contentGraph: $contentGraph,
            sourceOrigin: $command->sourceOrigin,
            targetOrigin: $command->targetOrigin,
            nodeAggregate: $nodeAggregate,
            parentNodeAggregateForCoverageFilter: $parentNodeAggregate,
        );

        return EventsToPublish::createEventsForStreamAndExpectedVersion(
            ContentStreamEventStreamName::fromContentStreamId($contentGraph->getContentStreamId())->getEventStreamName(),
            RebaseableCommand::enrichWithCommand(
                $command,
                $events
            ),
            $expectedVersion
        );
    }
}
