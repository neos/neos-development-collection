<?php

/*
 * This file is part of the Neos.ContentRepository package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

declare(strict_types=1);

namespace Neos\ContentRepository\Core\Projection\ContentGraph;

use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTag;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\NodeType\NodeTypeNames;
use Neos\ContentRepository\Core\Projection\ProjectionStateInterface;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateIds;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Workspace\ContentStreamId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;

/**
 * This is the MAIN ENTRY POINT for the Content Repository. This class exists only
 * **once per Content Repository**.
 *
 * The most important API method is {@see ContentGraphInterface::getSubgraph()},
 * where you can access the most important read model, the {@see ContentSubgraphInterface}.
 *
 * @api only the methods marked as API
 */
interface ContentGraphInterface extends ProjectionStateInterface
{
    /**
     * @api
     */
    public function getContentRepositoryId(): ContentRepositoryId;

    /**
     * The workspace this content graph is operating on
     * @api
     */
    public function getWorkspaceName(): WorkspaceName;

    /**
     * @api You most likely want to use {@see ContentRepository::getContentSubgraph()} because it automatically determines VisibilityConstraints for the current user.
     */
    public function getSubgraph(
        DimensionSpacePoint $dimensionSpacePoint,
        VisibilityConstraints $visibilityConstraints
    ): ContentSubgraphInterface;

    /**
     * @api
     */
    public function findRootNodeAggregateByType(
        NodeTypeName $nodeTypeName
    ): ?NodeAggregate;

    /**
     * @api
     */
    public function findRootNodeAggregates(
        Filter\FindRootNodeAggregatesFilter $filter,
    ): NodeAggregates;

    /**
     * @api
     */
    public function findNodeAggregatesByType(
        NodeTypeName $nodeTypeName
    ): NodeAggregates;

    /**
     * @api
     */
    public function findNodeAggregateById(
        NodeAggregateId $nodeAggregateId
    ): ?NodeAggregate;

    /**
     * @api
     * @return NodeAggregates the node aggregates that exist in this graph. The order is not defined.
     */
    public function findNodeAggregatesByIds(
        NodeAggregateIds $nodeAggregateIds
    ): NodeAggregates;

    /**
     * Returns all node types in use, from the graph projection
     *
     * @api
     */
    public function findUsedNodeTypeNames(): NodeTypeNames;

    /**
     * @internal only for consumption inside the Command Handler
     */
    public function findParentNodeAggregateByChildOriginDimensionSpacePoint(
        NodeAggregateId $childNodeAggregateId,
        OriginDimensionSpacePoint $childOriginDimensionSpacePoint
    ): ?NodeAggregate;

    /**
     * @internal only for consumption inside the Command Handler. The returned order of node aggregates is undefined and not to be relied upon
     */
    public function findParentNodeAggregates(
        NodeAggregateId $childNodeAggregateId
    ): NodeAggregates;

    /**
     * @internal the returned order of node aggregate ids is undefined and not to be relied upon
     */
    public function findAncestorNodeAggregateIds(
        NodeAggregateId $entryNodeAggregateId
    ): NodeAggregateIds;

    /**
     * In contrast to {@see findAncestorNodeAggregateIds()}, the ancestors of each ancestor are resolved in all dimension
     * space points, even in those where the entry node aggregate is not located below it.
     *
     * @internal only for consumption inside the Command Handler. The returned order of node aggregate ids is undefined and not to be relied upon
     */
    public function findAncestorNodeAggregateIdsAcrossDimensions(
        NodeAggregateId $entryNodeAggregateId
    ): NodeAggregateIds;

    /**
     * @internal only for consumption inside the Command Handler
     */
    public function findChildNodeAggregates(
        NodeAggregateId $parentNodeAggregateId
    ): NodeAggregates;

    /**
     * A node aggregate can have no or exactly one child node aggregate with a given name as enforced by constraint checks
     *
     * @internal only for consumption inside the Command Handler
     */
    public function findChildNodeAggregateByName(
        NodeAggregateId $parentNodeAggregateId,
        NodeName $name
    ): ?NodeAggregate;

    /**
     * @internal only for consumption inside the Command Handler
     */
    public function findTetheredChildNodeAggregates(
        NodeAggregateId $parentNodeAggregateId
    ): NodeAggregates;

    /**
     * @internal only for consumption inside the Command Handler
     */
    public function getDimensionSpacePointsOccupiedByChildNodeName(
        NodeName $nodeName,
        NodeAggregateId $parentNodeAggregateId,
        OriginDimensionSpacePoint $parentNodeOriginDimensionSpacePoint,
        DimensionSpacePointSet $dimensionSpacePointsToCheck
    ): DimensionSpacePointSet;

    /**
     * @internal experimental api, the order of the returned node aggregates is undefined and does not follow the hierarchy
     */
    public function findNodeAggregatesTaggedBy(SubtreeTag $subtreeTag): NodeAggregates;

    /** @internal The content stream id where the workspace name points to for this instance */
    public function getContentStreamId(): ContentStreamId;
}
