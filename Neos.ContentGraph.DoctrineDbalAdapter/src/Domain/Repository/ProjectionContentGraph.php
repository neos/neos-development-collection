<?php

/*
 * This file is part of the Neos.ContentGraph.DoctrineDbalAdapter package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

declare(strict_types=1);

namespace Neos\ContentGraph\DoctrineDbalAdapter\Domain\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Neos\ContentGraph\DoctrineDbalAdapter\ContentGraphTableNames;
use Neos\ContentGraph\DoctrineDbalAdapter\DoctrineDbalContentGraphProjection;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\ContentStreamLayer;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\ContentStreamLayers;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\HierarchyRelation;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\HierarchyRelationId;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\NodeRecord;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\NodeRelationAnchorPoint;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\NodeSortPath;
use Neos\ContentGraph\DoctrineDbalAdapter\FractionalIndexing;
use Neos\ContentGraph\DoctrineDbalAdapter\NodeAggregateIdCondition;
use Neos\ContentGraph\DoctrineDbalAdapter\SqlTableSubqueryFactory;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;

/**
 * The read only content graph for use by the {@see DoctrineDbalContentGraphProjection}. This is the class for low-level operations
 * within the projection, where implementation details of the graph structure are known.
 *
 * This is NO PUBLIC API in any way.
 *
 * @internal
 */
class ProjectionContentGraph
{
    private SqlTableSubqueryFactory $subqueries;

    public function __construct(
        private readonly Connection $dbal,
        private readonly ContentGraphTableNames $tableNames,
        private readonly DimensionSpacePointsRepository $dimensionSpacePointsRepository,
    ) {
        $this->subqueries = SqlTableSubqueryFactory::for($this->tableNames);
    }

    public function findParentNode(
        ContentStreamLayers $contentStreamLayers,
        NodeAggregateId $childNodeAggregateId,
        OriginDimensionSpacePoint $originDimensionSpacePoint,
    ): ?NodeRecord {
        $nodeAggregateIdCondition = NodeAggregateIdCondition::forNodeAggregateId($childNodeAggregateId);
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($originDimensionSpacePoint->toDimensionSpacePoint())->withPossibleChildNodeAggregateId($nodeAggregateIdCondition);
        $parentNodeStatement = <<<SQL
            SELECT
                pn.*, ph.subtreetags, dsp.dimensionspacepoint AS origindimensionspacepoint
            FROM
                {$hierarchyRelationQuery->toSql()} AS ph
                INNER JOIN {$this->tableNames->node()} pn ON ph.parentnodeanchor = pn.relationanchorpoint
                INNER JOIN {$this->tableNames->dimensionSpacePoints()} dsp ON pn.origindimensionspacepointhash = dsp.hash
            WHERE ph.childnodeanchor IN (
                SELECT cn.relationanchorpoint FROM {$this->tableNames->node()} cn
                    WHERE {$nodeAggregateIdCondition->toWhereSql('cn')}
                      AND cn.origindimensionspacepointhash = {$hierarchyRelationQuery->getParameters()->getReference('dimensionSpacePointHash')}
            )
        SQL;
        try {
            $nodeRow = $this->dbal->fetchAssociative($parentNodeStatement, [
                ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalValues(),
            ], [
                ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load parent node for content stream %s, child node aggregate id %s, origin dimension space point %s from database: %s', $contentStreamLayers->toDebugString(), $childNodeAggregateId->value, $originDimensionSpacePoint->toJson(), $e->getMessage()), 1716475976, $e);
        }

        return $nodeRow ? NodeRecord::fromDatabaseRow($nodeRow) : null;
    }

    public function findNodeInAggregate(
        ContentStreamLayers $contentStreamLayers,
        NodeAggregateId $nodeAggregateId,
        DimensionSpacePoint $coveredDimensionSpacePoint,
    ): ?NodeRecord {
        $nodeAggregateIdCondition = NodeAggregateIdCondition::forNodeAggregateId($nodeAggregateId);
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($coveredDimensionSpacePoint)->withPossibleChildNodeAggregateId($nodeAggregateIdCondition);
        $nodeInAggregateStatement = <<<SQL
            SELECT
                n.*, h.subtreetags, dsp.dimensionspacepoint AS origindimensionspacepoint
            FROM
                {$this->tableNames->node()} n
                INNER JOIN {$hierarchyRelationQuery->toSql()} h ON h.childnodeanchor = n.relationanchorpoint
                INNER JOIN {$this->tableNames->dimensionSpacePoints()} dsp ON n.origindimensionspacepointhash = dsp.hash
            WHERE
                {$nodeAggregateIdCondition->toWhereSql('n')}
        SQL;
        try {
            $nodeRow = $this->dbal->fetchAssociative($nodeInAggregateStatement, [
                ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalValues(),
            ], [
                ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load node for content stream %s, aggregate id %s and covered dimension space point %s from database: %s', $contentStreamLayers->toDebugString(), $nodeAggregateId->value, $coveredDimensionSpacePoint->toJson(), $e->getMessage()), 1716474165, $e);
        }

        return $nodeRow ? NodeRecord::fromDatabaseRow($nodeRow) : null;
    }

    public function getAnchorPointForNodeAndOriginDimensionSpacePointAndContentStream(
        NodeAggregateId $nodeAggregateId,
        OriginDimensionSpacePoint $originDimensionSpacePoint,
        ContentStreamLayers $contentStreamLayers,
    ): ?NodeRelationAnchorPoint {
        $nodeAggregateIdCondition = NodeAggregateIdCondition::forNodeAggregateId($nodeAggregateId);
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withPossibleChildNodeAggregateId($nodeAggregateIdCondition);
        $relationAnchorPointsStatement = <<<SQL
            SELECT
                DISTINCT n.relationanchorpoint
            FROM
                {$this->tableNames->node()} n
                INNER JOIN {$hierarchyRelationQuery->toSql()} AS h ON h.childnodeanchor = n.relationanchorpoint
            WHERE
                {$nodeAggregateIdCondition->toWhereSql('n')}
                AND n.origindimensionspacepointhash = :originDimensionSpacePointHash
        SQL;
        try {
            $relationAnchorPoints = $this->dbal->fetchFirstColumn($relationAnchorPointsStatement, [
                'originDimensionSpacePointHash' => $originDimensionSpacePoint->hash,
                ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalValues(),
            ], [
                ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load node anchor points for content stream %s, node aggregate %s and origin dimension space point %s from database: %s', $contentStreamLayers->toDebugString(), $nodeAggregateId->value, $originDimensionSpacePoint->toJson(), $e->getMessage()), 1716474224, $e);
        }

        if (count($relationAnchorPoints) > 1) {
            throw new \RuntimeException(sprintf('More than one node anchor point for content stream: %s, node aggregate id: %s and origin dimension space point: %s – this should not happen and might be a conceptual problem!', $contentStreamLayers->toDebugString(), $nodeAggregateId->value, $originDimensionSpacePoint->toJson()), 1716474484);
        }
        return $relationAnchorPoints === [] ? null : NodeRelationAnchorPoint::fromInteger($relationAnchorPoints[0]);
    }

    /**
     * @return iterable<NodeRelationAnchorPoint>
     */
    public function getAnchorPointsForNodeAggregateInContentStream(
        NodeAggregateId $nodeAggregateId,
        ContentStreamLayers $contentStreamLayers,
    ): iterable {
        $nodeAggregateIdCondition = NodeAggregateIdCondition::forNodeAggregateId($nodeAggregateId);
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withPossibleChildNodeAggregateId($nodeAggregateIdCondition);
        $relationAnchorPointsStatement = <<<SQL
            SELECT
                DISTINCT n.relationanchorpoint
            FROM
                {$this->tableNames->node()} n
                INNER JOIN {$hierarchyRelationQuery->toSql()} h ON h.childnodeanchor = n.relationanchorpoint
            WHERE
                {$nodeAggregateIdCondition->toWhereSql('n')}
        SQL;
        try {
            $relationAnchorPoints = $this->dbal->fetchFirstColumn($relationAnchorPointsStatement, [
                ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalValues(),
            ], [
                ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load node anchor points for content stream %s and node aggregate id %s from database: %s', $contentStreamLayers->toDebugString(), $nodeAggregateId->value, $e->getMessage()), 1716474706, $e);
        }

        return array_map(NodeRelationAnchorPoint::fromInteger(...), $relationAnchorPoints);
    }

    public function getNodeByAnchorPoint(NodeRelationAnchorPoint $nodeRelationAnchorPoint): ?NodeRecord
    {
        $nodeByAnchorPointStatement = <<<SQL
            SELECT
                n.*, dsp.dimensionspacepoint AS origindimensionspacepoint
            FROM
                {$this->tableNames->node()} n
                INNER JOIN {$this->tableNames->dimensionSpacePoints()} dsp ON n.origindimensionspacepointhash = dsp.hash
            WHERE
                n.relationanchorpoint = :relationAnchorPoint
        SQL;
        try {
            $nodeRow = $this->dbal->fetchAssociative($nodeByAnchorPointStatement, [
                'relationAnchorPoint' => $nodeRelationAnchorPoint->value,
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load node for anchor point %s from database: %s', $nodeRelationAnchorPoint->value, $e->getMessage()), 1716474765, $e);
        }

        return $nodeRow ? NodeRecord::fromDatabaseRow($nodeRow) : null;
    }

    public function determineHierarchySortPath(
        NodeRelationAnchorPoint $parentAnchorPoint,
        ?NodeRelationAnchorPoint $succeedingSiblingAnchorPoint,
        ContentStreamLayers $contentStreamLayers,
        DimensionSpacePoint $dimensionSpacePoint,
    ): NodeSortPath {

        $succeedingSiblingRelationData = null;
        $precedingSiblingRelationData = null;
        if ($succeedingSiblingAnchorPoint) {
            [$succeedingSiblingRelationData, $precedingSiblingRelationData] = $this->getDirectSiblingsRelationData($contentStreamLayers, $dimensionSpacePoint, $parentAnchorPoint, $succeedingSiblingAnchorPoint);
        }

        if ($succeedingSiblingAnchorPoint && $succeedingSiblingRelationData !== null) {
            $succeedingSiblingSortPath = NodeSortPath::fromString($succeedingSiblingRelationData['sortpath']);
            $precedingSiblingSortPath = null;
            if ($precedingSiblingRelationData['sortpath'] ?? false) {
                $precedingSiblingSortPath = NodeSortPath::fromString($precedingSiblingRelationData['sortpath']);
            }

            $newSortPathFragment = FractionalIndexing::generateKeyBetween($precedingSiblingSortPath?->getNodeSortKey(), $succeedingSiblingSortPath->getNodeSortKey());
            $sortPath = $succeedingSiblingSortPath->withReplacedNodeSortKey($newSortPathFragment);
        } else {
            $rightmostPrecedingSiblingRelationData = $this->getRightmostPrecedingSiblingRelationData($contentStreamLayers, $dimensionSpacePoint, $parentAnchorPoint);
            if ($rightmostPrecedingSiblingRelationData['sortpath'] ?? false) {
                $rightmostPrecedingSiblingSortPath = NodeSortPath::fromString($rightmostPrecedingSiblingRelationData['sortpath']);
                $newSortPathFragment = FractionalIndexing::generateKeyBetween($rightmostPrecedingSiblingSortPath->getNodeSortKey(), null);
                $sortPath = $rightmostPrecedingSiblingSortPath->withReplacedNodeSortKey($newSortPathFragment);
            } else {
                $newSortPathFragment = FractionalIndexing::generateKeyBetween(null, null);
                if (!$parentAnchorPoint->equals(NodeRelationAnchorPoint::forRootEdge())) {
                    $parentRelationData = $this->getParentRelationData($contentStreamLayers, $dimensionSpacePoint, $parentAnchorPoint);
                    $parentSortPath = NodeSortPath::fromString($parentRelationData['sortpath']);
                    $sortPath = $parentSortPath->withAddedNodeSortKeySegment($newSortPathFragment);
                } else {
                    $sortPath = NodeSortPath::fromString($newSortPathFragment);
                }

            }
        }

        return $sortPath;
    }

    /**
     * Returns outgoing hierarchy relations in ascending order by sort path.
     *
     * @return array<HierarchyRelation>
     */
    public function getOutgoingHierarchyRelationsForNodeAndSubgraph(
        NodeRelationAnchorPoint $parentAnchorPoint,
        ContentStreamLayers $contentStreamLayers,
        DimensionSpacePoint $dimensionSpacePoint,
    ): array {
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($dimensionSpacePoint)->withParentNodeRelationAnchor($parentAnchorPoint);
        $outgoingHierarchyRelationsStatement = <<<SQL
            SELECT h.* 
            FROM 
                {$hierarchyRelationQuery->toSql()} h
            ORDER BY h.sortpath
        SQL;
        try {
            $rows = $this->dbal->fetchAllAssociative($outgoingHierarchyRelationsStatement, [
                ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
            ], [
                ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load outgoing hierarchy relations for content stream %s, parent anchor point %s and dimension space point %s from database: %s', $contentStreamLayers->toDebugString(), $parentAnchorPoint->value, $dimensionSpacePoint->toJson(), $e->getMessage()), 1716475151, $e);
        }
        return array_map($this->mapRawDataToHierarchyRelation(...), $rows);
    }

    /**
     * @return array<string, HierarchyRelation> indexed by the dimension space point hash: ['<dimensionSpacePointHash>' => HierarchyRelation, ...]
     */
    public function findIngoingHierarchyRelationsForNode(
        NodeRelationAnchorPoint $childAnchorPoint,
        ContentStreamLayers $contentStreamLayers,
        ?DimensionSpacePointSet $restrictToSet = null,
    ): array {
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withChildNodeRelationAnchor($childAnchorPoint);
        if ($restrictToSet !== null) {
            $hierarchyRelationQuery = $hierarchyRelationQuery->withDimensionSpacePoints($restrictToSet);
        }
        $ingoingHierarchyRelationsStatement = <<<SQL
            {$hierarchyRelationQuery->toSql()}
        SQL;
        try {
            $rows = $this->dbal->fetchAllAssociative(
                $ingoingHierarchyRelationsStatement,
                $hierarchyRelationQuery->getParameters()->toDbalValues(),
                $hierarchyRelationQuery->getParameters()->toDbalTypes()
            );
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load ingoing hierarchy relations for content stream %s, child anchor point %s and dimension space points %s from database: %s', $contentStreamLayers->toDebugString(), $childAnchorPoint->value, $restrictToSet?->toJson() ?? '[any]', $e->getMessage()), 1716476299, $e);
        }
        $relations = [];
        foreach ($rows as $row) {
            $relations[(string)$row['dimensionspacepointhash']] = $this->mapRawDataToHierarchyRelation($row);
        }
        return $relations;
    }

    /**
     * @return array<int, HierarchyRelation>
     */
    public function findOutgoingHierarchyRelationsForNode(
        NodeRelationAnchorPoint $parentAnchorPoint,
        ContentStreamLayers $contentStreamLayers,
        ?DimensionSpacePointSet $restrictToSet = null,
    ): array {
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withParentNodeRelationAnchor($parentAnchorPoint);
        if ($restrictToSet !== null) {
            $hierarchyRelationQuery = $hierarchyRelationQuery->withDimensionSpacePoints($restrictToSet);
        }
        $outgoingHierarchyRelationsStatement = <<<SQL
            {$hierarchyRelationQuery->toSql()}
        SQL;
        try {
            $rows = $this->dbal->fetchAllAssociative(
                $outgoingHierarchyRelationsStatement,
                $hierarchyRelationQuery->getParameters()->toDbalValues(),
                $hierarchyRelationQuery->getParameters()->toDbalTypes(),
            );
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load outgoing hierarchy relations for content stream %s, parent anchor point %s and dimension space points %s from database: %s', $contentStreamLayers->toDebugString(), $parentAnchorPoint->value, $restrictToSet?->toJson() ?? '[any]', $e->getMessage()), 1716476573, $e);
        }
        $relations = [];
        foreach ($rows as $row) {
            $relations[] = $this->mapRawDataToHierarchyRelation($row);
        }
        return $relations;
    }

    /**
     * @return array<HierarchyRelation>
     */
    public function findOutgoingHierarchyRelationsForNodeAggregate(
        ContentStreamLayers $contentStreamLayers,
        NodeAggregateId $nodeAggregateId,
        DimensionSpacePointSet $dimensionSpacePointSet,
    ): array {
        $nodeAggregateIdCondition = NodeAggregateIdCondition::forNodeAggregateId($nodeAggregateId);
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoints($dimensionSpacePointSet)->withPossibleParentNodeAggregateId($nodeAggregateIdCondition);
        $outgoingHierarchyRelationsStatement = <<<SQL
            SELECT
                h.*
            FROM
                {$hierarchyRelationQuery->toSql()} h
                INNER JOIN {$this->tableNames->node()} n ON h.parentnodeanchor = n.relationanchorpoint
            WHERE
                {$nodeAggregateIdCondition->toWhereSql('n')}
        SQL;
        try {
            $rows = $this->dbal->fetchAllAssociative($outgoingHierarchyRelationsStatement, [
                ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalValues(),
            ], [
                ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                ...$nodeAggregateIdCondition->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load outgoing hierarchy relations for content stream %s, node aggregate id %s and dimension space points %s from database: %s', $contentStreamLayers->toDebugString(), $nodeAggregateId->value, $dimensionSpacePointSet->toJson(), $e->getMessage()), 1716476690, $e);
        }
        return array_map($this->mapRawDataToHierarchyRelation(...), $rows);
    }

    /**
     * @return array<HierarchyRelation>
     */
    public function findIngoingHierarchyRelationsForNodeAggregate(
        ContentStreamLayers $contentStreamLayers,
        NodeAggregateId $nodeAggregateId,
        ?DimensionSpacePointSet $dimensionSpacePointSet = null,
    ): array {
        $nodeAggregateIdCondition = NodeAggregateIdCondition::forNodeAggregateId($nodeAggregateId);
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withPossibleChildNodeAggregateId($nodeAggregateIdCondition);
        if ($dimensionSpacePointSet) {
            $hierarchyRelationQuery = $hierarchyRelationQuery->withDimensionSpacePoints($dimensionSpacePointSet);
        }
        $ingoingHierarchyRelationsStatement = <<<SQL
            SELECT
                h.*
            FROM
                {$hierarchyRelationQuery->toSql()} h
                INNER JOIN {$this->tableNames->node()} n ON h.childnodeanchor = n.relationanchorpoint
            WHERE
                {$nodeAggregateIdCondition->toWhereSql('n')}
        SQL;
        $parameters = [
            ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
            ...$nodeAggregateIdCondition->getParameters()->toDbalValues(),
        ];
        $types = [
            ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
            ...$nodeAggregateIdCondition->getParameters()->toDbalTypes(),
        ];
        try {
            $rows = $this->dbal->fetchAllAssociative($ingoingHierarchyRelationsStatement, $parameters, $types);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load ingoing hierarchy relations for content stream %s, node aggregate id %s and dimension space points %s from database: %s', $contentStreamLayers->toDebugString(), $nodeAggregateId->value, $dimensionSpacePointSet?->toJson() ?? '[any]', $e->getMessage()), 1716476743, $e);
        }
        return array_map($this->mapRawDataToHierarchyRelation(...), $rows);
    }

    public function getAllContentStreamLayersAnchorPointIsContainedIn(
        NodeRelationAnchorPoint $nodeRelationAnchorPoint,
    ): ContentStreamLayers {
        $contentStreamLayersStatement = <<<SQL
            SELECT
                DISTINCT h.contentstreamlayer
            FROM
                -- using table instead of HierarchyRelationStatement because node rows can be shared for all layers 
                {$this->tableNames->hierarchyRelation()} h
            WHERE
                h.childnodeanchor = :nodeRelationAnchorPoint
        SQL;
        try {
            $contentStreamLayers = $this->dbal->fetchFirstColumn($contentStreamLayersStatement, [
                'nodeRelationAnchorPoint' => $nodeRelationAnchorPoint->value,
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load content stream layers for relation anchor point %s from database: %s', $nodeRelationAnchorPoint->value, $e->getMessage()), 1716478504, $e);
        }
        return ContentStreamLayers::fromArray($contentStreamLayers);
    }

    public function getContentStreamLayersHierarchyIdIsContainedIn(
        HierarchyRelationId $hierarchyRelationId,
        ContentStreamLayers $contentStreamLayers,
    ): ContentStreamLayers {
        $contentStreamLayersStatement = <<<SQL
            SELECT
                h.contentstreamlayer
            FROM
                -- using table instead of HierarchyRelationStatement because we want to find the matching hierarchy ids across layers
                {$this->tableNames->hierarchyRelation()} h
            WHERE
                h.id = :hierarchyRelationId
                AND h.contentstreamlayer IN (:contentStreamLayers) 
        SQL;
        try {
            $contentStreamLayers = $this->dbal->fetchFirstColumn($contentStreamLayersStatement, [
                'hierarchyRelationId' => $hierarchyRelationId->value,
                'contentStreamLayers' => $contentStreamLayers->toIntArray()
            ], [
                'contentStreamLayers' => ArrayParameterType::INTEGER
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load content stream layers for hierarchy relation id %s (%s) from database: %s', $hierarchyRelationId->value, $contentStreamLayers->toDebugString(), $e->getMessage()), 1793778769, $e);
        }
        return ContentStreamLayers::fromArray($contentStreamLayers);
    }

    /**
     * @param array<string,string> $rawData
     */
    private function mapRawDataToHierarchyRelation(array $rawData): HierarchyRelation
    {
        $dimensionSpacePoint = $this->dimensionSpacePointsRepository->getOriginDimensionSpacePointByHash(
            $rawData['dimensionspacepointhash']
        )->toDimensionSpacePoint();

        return new HierarchyRelation(
            HierarchyRelationId::fromInt((int)$rawData['id']),
            ContentStreamLayer::fromInt((int)$rawData['contentstreamlayer']),
            NodeRelationAnchorPoint::fromInteger((int)$rawData['parentnodeanchor']),
            NodeRelationAnchorPoint::fromInteger((int)$rawData['childnodeanchor']),
            $dimensionSpacePoint,
            NodeSortPath::fromString($rawData['sortpath']),
            NodeFactory::extractNodeTagsFromJson($rawData['subtreetags']),
        );
    }

    /**
     * Returns the sort paths of the succeeding sibling and its direct predecessor below the given parent.
     * The succeeding sibling must be a child of the parent, otherwise the lookup fails and an empty array is returned.
     * This shouldn't happen, but due to broken events with wrong succeeding sibling anchor points we need to handle it gracefully.
     *
     * @return array<int,null|array<string,mixed>>
     */
    private function getDirectSiblingsRelationData(ContentStreamLayers $contentStreamLayers, DimensionSpacePoint $dimensionSpacePoint, NodeRelationAnchorPoint $parentAnchorPoint, NodeRelationAnchorPoint $succeedingSiblingAnchorPoint): array
    {
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($dimensionSpacePoint);
        $childrenHierarchyRelationQuery = $hierarchyRelationQuery->withParentNodeRelationAnchor($parentAnchorPoint);
        // Find Succeeding siblings within children of the parentNodeAnchor to ensure succeedingSiblingAnchorPoint is a child of parentNodeAnchor
        $succeedingSiblingRelationQuery = $childrenHierarchyRelationQuery->withChildNodeRelationAnchor($succeedingSiblingAnchorPoint);
        $directSiblingRelationStatement = <<<SQL
                SELECT
                    h.sortpath
                FROM
                    {$childrenHierarchyRelationQuery->toSql()} h
                WHERE h.sortpath <= (
                    SELECT sortpath FROM {$succeedingSiblingRelationQuery->toSql()} s LIMIT 1
                )
                ORDER BY h.sortpath DESC
                LIMIT 2
            SQL;
        try {
            /** @var array<string,mixed> $directSiblingRelations */
            $directSiblingRelations = $this->dbal->fetchAllAssociative($directSiblingRelationStatement, [
                ...$childrenHierarchyRelationQuery->getParameters()->toDbalValues(),
                ...$succeedingSiblingRelationQuery->getParameters()->toDbalValues(),
            ], [
                ...$childrenHierarchyRelationQuery->getParameters()->toDbalTypes(),
                ...$succeedingSiblingRelationQuery->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load direct sibling relations for content stream %s, anchor point %s and dimension space point %s from database: %s', $contentStreamLayers->toDebugString(), $succeedingSiblingAnchorPoint->value, $dimensionSpacePoint->toJson(), $e->getMessage()), 1716474854, $e);
        }

        return array_pad($directSiblingRelations, 2, null);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function getRightmostPrecedingSiblingRelationData(ContentStreamLayers $contentStreamLayers, DimensionSpacePoint $dimensionSpacePoint, NodeRelationAnchorPoint $parentAnchorPoint): ?array
    {
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($dimensionSpacePoint)->withParentNodeRelationAnchor($parentAnchorPoint);
        $rightmostSucceedingSiblingRelationStatement = <<<SQL
                SELECT
                    h.sortpath
                FROM
                    {$hierarchyRelationQuery->toSql()} h
                -- select the MAX sortpath
                ORDER BY h.sortpath DESC
                LIMIT 1
            SQL;
        try {
            $rightmostPrecedingSiblingRelationData = $this->dbal->fetchAssociative($rightmostSucceedingSiblingRelationStatement, [
                ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
            ], [
                ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to fetch rightmost preceding sibling relation for content stream %s, anchor point %s and dimension space point %s from database: %s', $contentStreamLayers->toDebugString(), $parentAnchorPoint->value, $dimensionSpacePoint->toJson(), $e->getMessage()), 1797265001, $e);
        }
        return $rightmostPrecedingSiblingRelationData !== false ? $rightmostPrecedingSiblingRelationData : null;
    }

    /**
     * @return array<string,mixed>
     */
    private function getParentRelationData(ContentStreamLayers $contentStreamLayers, DimensionSpacePoint $dimensionSpacePoint, NodeRelationAnchorPoint $parentAnchorPoint): array
    {
        $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($dimensionSpacePoint)->withChildNodeRelationAnchor($parentAnchorPoint);
        $parentRelationStatement = <<<SQL
                SELECT
                    h.sortpath
                FROM
                    {$hierarchyRelationQuery->toSql()} h
                LIMIT 1
            SQL;
        try {
            $parentRelationData = $this->dbal->fetchAssociative($parentRelationStatement, [
                ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
            ], [
                ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to fetch parent relation for content stream %s, anchor point %s and dimension space point %s from database: %s', $contentStreamLayers->toDebugString(), $parentAnchorPoint->value, $dimensionSpacePoint->toJson(), $e->getMessage()), 1716475046, $e);
        }
        if ($parentRelationData === false) {
            throw new \RuntimeException(sprintf('Failed to fetch parent relation for content stream %s, anchor point %s and dimension space point %s from database.', $contentStreamLayers->toDebugString(), $parentAnchorPoint->value, $dimensionSpacePoint->toJson()), 1790352642);
        }
        return $parentRelationData;
    }
}
