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

namespace Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Neos\ContentGraph\DoctrineDbalAdapter\ContentGraphTableNames;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Repository\ContentStreamLayerFinder;
use Neos\ContentGraph\DoctrineDbalAdapter\HierarchyRelationSubquery;
use Neos\ContentGraph\DoctrineDbalAdapter\SqlTableSubqueryFactory;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\Projection\ContentGraph\ProjectionIntegrityViolationDetectorInterface;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateClassification;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Workspace\ContentStreamId;
use Neos\Error\Messages\Error;
use Neos\Error\Messages\Result;

/**
 * The Doctrine database backend implementation for projection invariant checks
 *
 * @internal
 */
final class ProjectionIntegrityViolationDetector implements ProjectionIntegrityViolationDetectorInterface
{
    private readonly SqlTableSubqueryFactory $subqueries;

    private readonly ContentStreamLayerFinder $contentStreamLayerFinder;

    public function __construct(
        private readonly Connection $dbal,
        private readonly ContentGraphTableNames $tableNames,
    ) {
        $this->subqueries = SqlTableSubqueryFactory::for($this->tableNames);
        $this->contentStreamLayerFinder = new ContentStreamLayerFinder($this->dbal, $tableNames);
    }

    public function hierarchyIntegrityIsProvided(): Result
    {
        $result = new Result();
        $disconnectedHierarchyRelationStatement = <<<SQL
            SELECT h.* FROM {$this->tableNames->hierarchyRelation()} h
            LEFT JOIN {$this->tableNames->node()} p ON h.parentnodeanchor = p.relationanchorpoint
            LEFT JOIN {$this->tableNames->node()} c ON h.childnodeanchor = c.relationanchorpoint
            WHERE h.parentnodeanchor != :rootNodeAnchor
            AND (
                p.relationanchorpoint IS NULL
                OR c.relationanchorpoint IS NULL
            )
        SQL;
        try {
            $disconnectedHierarchyRelationRecords = $this->dbal->executeQuery($disconnectedHierarchyRelationStatement, [
                'rootNodeAnchor' => NodeRelationAnchorPoint::forRootEdge()->value
            ])->fetchAllAssociative();
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load disconnected hierarchy relations: %s', $e->getMessage()), 1716491735, $e);
        }

        foreach ($disconnectedHierarchyRelationRecords as $record) {
            $result->addError(new Error(
                'Hierarchy relation ' . \json_encode($record)
                . ' is disconnected.',
                self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED
            ));
        }

        $invalidlyHashedHierarchyRelationStatement = <<<SQL
            SELECT
                *
            FROM {$this->tableNames->hierarchyRelation()} h
            LEFT JOIN {$this->tableNames->dimensionSpacePoints()} dsp
                ON dsp.hash = h.dimensionspacepointhash
            WHERE dsp.dimensionspacepoint IS NULL
                AND h.dimensionspacepointhash IS NOT NULL
        SQL;
        try {
            $invalidlyHashedHierarchyRelationRecords = $this->dbal->fetchAllAssociative($invalidlyHashedHierarchyRelationStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load invalid hashed hierarchy relations: %s', $e->getMessage()), 1716491994, $e);
        }

        foreach ($invalidlyHashedHierarchyRelationRecords as $record) {
            $result->addError(new Error(
                'Hierarchy relation ' . \json_encode($record)
                . ' has an invalid dimension space point hash.',
                self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED
            ));
        }

        $hierarchyRelationsWithMissingTagSetStatement = <<<SQL
            SELECT
                h.*
            FROM {$this->tableNames->hierarchyRelation()} h
            LEFT JOIN {$this->tableNames->tagSet()} ts
                ON ts.id = h.tagsetid
            WHERE ts.id IS NULL
                AND h.tagsetid != :emptyTagSetId
        SQL;
        try {
            $hierarchyRelationRecordsWithMissingTagSet = $this->dbal->fetchAllAssociative($hierarchyRelationsWithMissingTagSetStatement, [
                'emptyTagSetId' => TagSets::EMPTY
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load hierarchy relations with missing tag sets: %s', $e->getMessage()), 1797603011, $e);
        }

        foreach ($hierarchyRelationRecordsWithMissingTagSet as $record) {
            $result->addError(new Error(
                'Hierarchy relation ' . \json_encode($record)
                . ' references a tag set that does not exist.',
                self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED
            ));
        }

        $hierarchyRelationsAppearingMultipleTimesStatement = <<<SQL
            SELECT
                COUNT(*) as uniquenessCounter,
                c.nodeaggregateid,
                h.dimensionspacepointhash,
                h.contentstreamid
            FROM {$this->allContentStreamHierarchiesSql()} AS h
                LEFT JOIN {$this->tableNames->node()} p ON h.parentnodeanchor = p.relationanchorpoint
                LEFT JOIN {$this->tableNames->node()} c ON h.childnodeanchor = c.relationanchorpoint
            WHERE
                h.parentnodeanchor != :rootNodeAnchor
            GROUP BY
                p.nodeaggregateid,
                c.nodeaggregateid,
                h.dimensionspacepointhash,
                h.contentstreamid
            HAVING uniquenessCounter > 1
        SQL;
        try {
            $hierarchyRelationRecordsAppearingMultipleTimes = $this->dbal->fetchAllAssociative($hierarchyRelationsAppearingMultipleTimesStatement, [
                'rootNodeAnchor' => NodeRelationAnchorPoint::forRootEdge()->value
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load hierarchy relations that appear multiple times: %s', $e->getMessage()), 1716495277, $e);
        }
        foreach ($hierarchyRelationRecordsAppearingMultipleTimes as $record) {
            $result->addError(new Error(
                'Hierarchy relation ' . \json_encode($record)
                . ' appears multiple times.',
                self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED
            ));
        }

        $result->merge($this->contentStreamLayersIntegrityIsProvided());
        $result->merge($this->sortPathAndDepthIntegrityIsProvided());

        return $result;
    }

    private function contentStreamLayersIntegrityIsProvided(): Result
    {
        $contentStreamIdsWithRedundantLayersStatement = <<<SQL
            SELECT subquery.contentStreamIds, MIN(subquery.contentStreamLayer) AS minContentStreamLayer, MAX(subquery.contentStreamLayer) as maxContentStreamLayer
            FROM (
                SELECT
                    contentStreamLayer,
                    GROUP_CONCAT(contentStreamId ORDER BY contentStreamId) as contentStreamIds FROM {$this->tableNames->contentStreamLayer()}
                GROUP BY contentStreamLayer
                ORDER BY contentStreamLayer
            ) AS subquery GROUP BY subquery.contentStreamIds
            HAVING COUNT(*) > 1
        SQL;

        try {
            $contentStreamIdsWithRedundantLayers = $this->dbal->fetchAllAssociative($contentStreamIdsWithRedundantLayersStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load redundant content stream layers: %s', $e->getMessage()), 1776353441, $e);
        }

        $result = new Result();

        foreach ($contentStreamIdsWithRedundantLayers as $row) {
            $result->addError(new Error('Redundant layer %2$s to %3$s found for content streams %1$s', self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED, [$row['contentStreamIds'], $row['minContentStreamLayer'], $row['maxContentStreamLayer']]));
        }

        $hierarchiesForMissingContentStreamLayersStatement = <<<SQL
            SELECT DISTINCT h.contentstreamlayer
            FROM {$this->tableNames->hierarchyRelation()} AS h
                    LEFT JOIN {$this->tableNames->contentStreamLayer()} as l
            ON h.contentstreamlayer = l.contentstreamlayer
            WHERE l.contentstreamlayer IS NULL        
        SQL;

        try {
            $hierarchiesForMissingContentStreamLayers = $this->dbal->fetchFirstColumn($hierarchiesForMissingContentStreamLayersStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load hierarchies for missing content stream layers: %s', $e->getMessage()), 1776339670, $e);
        }

        foreach ($hierarchiesForMissingContentStreamLayers as $row) {
            $result->addError(
                new Error(
                    'Hierarchies exist in layer %s but no content stream references that layer.',
                    self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED,
                    [$row]
                )
            );
        }

        $parentLayersWithoutHierarchiesStatement = <<<SQL
        SELECT l.contentStreamId, l.parentContentStreamLayer
            FROM {$this->tableNames->hierarchyRelation()} AS h
            RIGHT JOIN (
                -- query to select all parent layers per content stream if exist
                SELECT l.contentStreamId, MAX(l.contentStreamLayer) AS parentContentStreamLayer FROM {$this->tableNames->contentStreamLayer()} AS l
                  INNER JOIN (
                    SELECT MAX(l.contentStreamLayer) AS contentStreamWriteLayer, l.contentStreamId FROM {$this->tableNames->contentStreamLayer()} AS l
                    GROUP BY l.contentStreamId
                  ) AS subquery ON l.contentStreamId = subquery.contentStreamId AND l.contentStreamLayer < subquery.contentStreamWriteLayer
                GROUP BY l.contentStreamId
            ) AS l ON h.contentStreamLayer = l.parentContentStreamLayer
        WHERE h.contentStreamLayer IS NULL
        SQL;

        try {
            $parentLayersWithoutHierarchies = $this->dbal->fetchAllAssociative($parentLayersWithoutHierarchiesStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to find obsolete parent layers: %s', $e->getMessage()), 1776353433, $e);
        }

        foreach ($parentLayersWithoutHierarchies as $row) {
            $result->addError(new Error('Parent layer %s of content stream %s does not contain hierarchies and is obsolete.', self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED, [$row['parentContentStreamLayer'], $row['contentStreamId']]));
        }

        $nodesForMissingHierarchiesStatement = <<<SQL
            SELECT nodeaggregateid, relationanchorpoint
            FROM {$this->tableNames->node()} n
            LEFT JOIN {$this->tableNames->hierarchyRelation()} h
                ON h.childnodeanchor = n.relationanchorpoint
            WHERE h.childnodeanchor IS NULL    
        SQL;

        try {
            $nodesForMissingHierarchies = $this->dbal->fetchAllAssociative($nodesForMissingHierarchiesStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load nodes for missing hierarchies: %s', $e->getMessage()), 1776353433, $e);
        }

        foreach ($nodesForMissingHierarchies as $row) {
            $result->addError(new Error('Node %s (relationanchorpoint %d) found but no hierarchy references that node.', self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED, [$row['nodeaggregateid'], $row['relationanchorpoint']]));
        }

        $rootLayerHierarchyDeletionsStatement = <<<SQL
            SELECT h.id, h.contentStreamLayer, l.contentStreamId
                FROM {$this->tableNames->hierarchyRelation()} h
                INNER JOIN (
                    -- root layers
                    SELECT DISTINCT MIN(l.contentStreamLayer) as rootContentStreamLayer, l.contentStreamId FROM {$this->tableNames->contentStreamLayer()} AS l
                        GROUP BY l.contentStreamId
                ) AS l ON h.contentStreamLayer = l.rootContentStreamLayer 
            WHERE h.childnodeanchor IS NULL OR h.dimensionspacepointhash IS NULL   
        SQL;

        try {
            $rootLayerHierarchyDeletions = $this->dbal->fetchAllAssociative($rootLayerHierarchyDeletionsStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load nodes for missing hierarchies: %s', $e->getMessage()), 1776353433, $e);
        }

        foreach ($rootLayerHierarchyDeletions as $row) {
            $result->addError(new Error('Hierarchy (id %d) with null values found in root layer %d of content stream %s. Expect row to be removed.', self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED, [$row['id'], $row['contentStreamLayer'], $row['contentStreamId']]));
        }

        return $result;
    }

    private function sortPathAndDepthIntegrityIsProvided(): Result
    {
        $result = new Result();

        $sql = <<<SQL
            SELECT
                    h.id,
                    h.contentstreamid,
                    h.contentstreamlayer,
                    h.dimensionspacepointhash,
                    h.sortpath,
                    h.depth,
                    ph.sortpath AS parentsortpath,
                    ph.depth AS parentdepth
                FROM {$this->allContentStreamHierarchiesSql()} AS h
                LEFT JOIN {$this->allContentStreamHierarchiesSql()} AS ph
                    ON ph.childnodeanchor = h.parentnodeanchor
                    AND ph.contentstreamid = h.contentstreamid
                    AND ph.dimensionspacepointhash = h.dimensionspacepointhash
                WHERE
                    h.sortpath IS NOT NULL
                    AND (
                        -- depth is equal the segments count in sortpath
                        h.depth <> LENGTH(h.sortpath) - LENGTH(REPLACE(h.sortpath, '/', ''))
                        -- parent depth is one less than current
                        OR h.depth <> ph.depth + 1
                        -- parent sortpath is prefix of current sortpath
                        OR LEFT(h.sortpath, LENGTH(ph.sortpath) + 1) <> CONCAT(ph.sortpath, '/')
                );
            SQL;
        try {
            $sortPathAndDepthIntegrityViolations = $this->dbal->fetchAllAssociative($sql);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load sortPath and depth integrity violations: %s', $e->getMessage()), 1776353433, $e);
        }

        foreach ($sortPathAndDepthIntegrityViolations as $row) {
            $result->addError($a = new Error('SortPath or depth of row %d do not match their parent values or they are not consistent with each other. (sortPath: %s, parent sortPath: %s, depth: %d, parent depth: %s)', self::ERROR_CODE_HIERARCHY_INTEGRITY_IS_COMPROMISED, [$row['id'], $row['sortpath'], $row['depth'], $row['parentsortpath'], $row['parentdepth']]));
        }

        return $result;
    }

    public function siblingsAreDistinctlySorted(): Result
    {
        $result = new Result();

        $ambiguouslySortedHierarchyRelationStatement = <<<SQL
            SELECT
                h.contentstreamid,
                h.dimensionspacepointhash,
                h.parentnodeanchor,
                COUNT(h.sortpath)
            FROM
                {$this->allContentStreamHierarchiesSql()} AS h
            GROUP BY
                h.contentstreamid,
                h.sortpath,
                h.parentnodeanchor,
                h.dimensionspacepointhash
            HAVING
                COUNT(sortpath) > 1
        SQL;
        try {
            $ambiguouslySortedHierarchyRelationRecords = $this->dbal->executeQuery($ambiguouslySortedHierarchyRelationStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load ambiguously sorted hierarchy relations: %s', $e->getMessage()), 1716492251, $e);
        }
        if ($ambiguouslySortedHierarchyRelationRecords->columnCount() === 0) {
            return $result;
        }

        $dimensionSpacePoints = $this->findProjectedDimensionSpacePoints();

        $ambiguouslySortedNodesStatement = <<<SQL
            SELECT nodeaggregateid
            FROM {$this->tableNames->node()} n
            LEFT JOIN {$this->allContentStreamHierarchiesSql()} ph
            ON ph.childnodeanchor = n.relationanchorpoint
            WHERE ph.parentnodeanchor = :relationAnchorPoint
        SQL;
        foreach ($ambiguouslySortedHierarchyRelationRecords->iterateAssociative() as $hierarchyRelationRecord) {
            try {
                $ambiguouslySortedNodeRecords = $this->dbal->fetchAllAssociative($ambiguouslySortedNodesStatement, [
                    'relationAnchorPoint' => $hierarchyRelationRecord['parentnodeanchor'],
                ]);
            } catch (DBALException $e) {
                throw new \RuntimeException(sprintf('Failed to load ambiguously sorted nodes: %s', $e->getMessage()), 1716492358, $e);
            }

            $result->addError(new Error(
                'Siblings ' . implode(', ', array_map(static fn (array $record) => $record['nodeaggregateid'], $ambiguouslySortedNodeRecords))
                . ' are ambiguously sorted in content stream ' . $hierarchyRelationRecord['contentstreamid']
                . ' and dimension space point ' . $dimensionSpacePoints[$hierarchyRelationRecord['dimensionspacepointhash']]?->toJson(),
                self::ERROR_CODE_SIBLINGS_ARE_AMBIGUOUSLY_SORTED
            ));
        }

        return $result;
    }

    public function tetheredNodesAreNamed(): Result
    {
        $result = new Result();
        $unnamedTetheredNodesStatement = <<<SQL
            SELECT
                n.nodeaggregateid, h.contentstreamlayer
            FROM
                {$this->tableNames->node()} n
                INNER JOIN {$this->tableNames->hierarchyRelation()} h ON h.childnodeanchor = n.relationanchorpoint
            WHERE
                n.classification = :tethered
                AND n.name IS NULL
            GROUP BY
                n.nodeaggregateid, h.contentstreamlayer
        SQL;
        try {
            $unnamedTetheredNodeRecords = $this->dbal->fetchAllAssociative($unnamedTetheredNodesStatement, [
                'tethered' => NodeAggregateClassification::CLASSIFICATION_TETHERED->value
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load unnamed tethered nodes: %s', $e->getMessage()), 1716492549, $e);
        }

        foreach ($unnamedTetheredNodeRecords as $unnamedTetheredNodeRecord) {
            $result->addError(new Error(
                'Node aggregate ' . $unnamedTetheredNodeRecord['nodeaggregateid']
                . ' is unnamed in content stream ' . $unnamedTetheredNodeRecord['contentstreamlayer'] . '.',
                self::ERROR_CODE_TETHERED_NODE_IS_UNNAMED
            ));
        }

        return $result;
    }

    public function subtreeTagsAreInherited(): Result
    {
        $result = new Result();

        // NOTE:
        // This part determines if a parent hierarchy relation contains subtree tags that are not existing in the child relation.
        // The subtree tags are stored in the interned tag sets referenced by `tagsetid` (0 = no tags, no row).
        // This could probably be solved with JSON_ARRAY_INTERSECT(JSON_KEYS(pts.tags), JSON_KEYS(ts.tags) but unfortunately that's only available with MariaDB 11.2+ according to https://mariadb.com/kb/en/json_array_intersect/
        $hierarchyRelationsWithMissingSubtreeTagsStatement = <<<SQL
            SELECT
                ph.*
            FROM
                {$this->tableNames->hierarchyRelation()} h
                INNER JOIN {$this->tableNames->hierarchyRelation()} ph
                    ON ph.childnodeanchor = h.parentnodeanchor
                    AND ph.contentstreamlayer = h.contentstreamlayer
                    AND ph.dimensionspacepointhash = h.dimensionspacepointhash
                INNER JOIN {$this->tableNames->tagSet()} pts ON pts.id = ph.tagsetid
                LEFT JOIN {$this->tableNames->tagSet()} ts ON ts.id = h.tagsetid
            WHERE
                EXISTS (
                    SELECT t.tag FROM JSON_TABLE(JSON_KEYS(pts.tags), '\$[*]' COLUMNS(tag VARCHAR(30) PATH '\$')) t WHERE JSON_CONTAINS_PATH(COALESCE(ts.tags, '{}'), 'all', CONCAT('\$."', t.tag, '"')) = 0
                )
        SQL;
        try {
            $hierarchyRelationsWithMissingSubtreeTags = $this->dbal->fetchAllAssociative($hierarchyRelationsWithMissingSubtreeTagsStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load hierarchy relations with missing subtree tags: %s', $e->getMessage()), 1716492658, $e);
        }

        foreach ($hierarchyRelationsWithMissingSubtreeTags as $hierarchyRelation) {
            $result->addError(new Error(
                'Hierarchy relation ' . \json_encode($hierarchyRelation)
                . ' is missing inherited subtree tags from the parent relation.',
                self::ERROR_CODE_NODE_HAS_MISSING_SUBTREE_TAG
            ));
        }

        return $result;
    }

    public function referenceIntegrityIsProvided(): Result
    {
        $result = new Result();

        $referenceRelationRecordsDetachedFromSourceStatement = <<<SQL
            SELECT
                *
            FROM
                {$this->tableNames->referenceRelation()}
            WHERE
                nodeanchorpoint NOT IN (
                    SELECT relationanchorpoint FROM {$this->tableNames->node()}
                )
        SQL;
        try {
            $referenceRelationRecordsDetachedFromSource = $this->dbal->fetchAllAssociative($referenceRelationRecordsDetachedFromSourceStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load detached reference relations: %s', $e->getMessage()), 1716492786, $e);
        }

        foreach ($referenceRelationRecordsDetachedFromSource as $record) {
            $result->addError(new Error(
                'Reference relation ' . \json_encode($record)
                . ' is detached from its origin.',
                self::ERROR_CODE_REFERENCE_INTEGRITY_IS_COMPROMISED
            ));
        }

        $referenceRelationRecordsWithInvalidTargetStatement = <<<SQL
            SELECT
                sh.contentstreamid,
                s.nodeaggregateid AS sourceNodeAggregateId,
                r.destinationnodeaggregateid AS destinationNodeAggregateId
            FROM
                {$this->tableNames->referenceRelation()} r
                INNER JOIN {$this->tableNames->node()} s ON r.nodeanchorpoint = s.relationanchorpoint
                INNER JOIN {$this->allContentStreamHierarchiesSql()} sh ON r.nodeanchorpoint = sh.childnodeanchor
                LEFT JOIN (
                    {$this->tableNames->node()} d
                    INNER JOIN {$this->allContentStreamHierarchiesSql()} dh ON d.relationanchorpoint = dh.childnodeanchor
                ) ON r.destinationnodeaggregateid = d.nodeaggregateid
                  AND sh.contentstreamid = dh.contentstreamid
                  AND sh.dimensionspacepointhash = dh.dimensionspacepointhash
                WHERE
                    d.nodeaggregateid IS NULL
                GROUP BY
                    s.nodeaggregateid,
                    sh.contentstreamid,
                    r.destinationnodeaggregateid
        SQL;
        try {
            $referenceRelationRecordsWithInvalidTarget = $this->dbal->fetchAllAssociative($referenceRelationRecordsWithInvalidTargetStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load reference relations with invalid target: %s', $e->getMessage()), 1716492909, $e);
        }

        foreach ($referenceRelationRecordsWithInvalidTarget as $record) {
            $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation(
                $this->contentStreamLayerFinder->getContentStreamLayers(
                    ContentStreamId::fromString($record['contentstreamid'])
                )
            );
            $destinationNodeAggregateExistStatement = <<<SQL
            SELECT 1 FROM {$hierarchyRelationQuery->toSql()} h
                INNER JOIN {$this->tableNames->node()} AS n ON n.relationanchorpoint = h.childnodeanchor
            WHERE n.nodeaggregateid = :destinationNodeAggregateId
            LIMIT 1
            SQL;
            try {
                $destinationNodeAggregateExist = $this->dbal->fetchOne($destinationNodeAggregateExistStatement, [
                    'destinationNodeAggregateId' => $record['destinationNodeAggregateId'],
                    ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                ], [
                    ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                ]);
            } catch (DBALException $e) {
                throw new \RuntimeException(sprintf('Failed to check if node aggregate exists: %s', $e->getMessage()), 1777651107, $e);
            }

            if ($destinationNodeAggregateExist === false) {
                // Neos 9.0 intentionally treats references like symlinks, which means that when removing the destination node the reference edge is not removed.
                // Thus, we do not yield an error. See https://github.com/neos/neos-development-collection/issues/5809
                continue;
            }
            $result->addError(new Error(
                'Destination node aggregate ' . $record['destinationNodeAggregateId']
                . ' does not cover any dimension space points the source ' . $record['sourceNodeAggregateId']
                . ' does in content stream ' . $record['contentstreamid'],
                self::ERROR_CODE_REFERENCE_INTEGRITY_IS_COMPROMISED
            ));
        }

        return $result;
    }

    /**
     * This is provided by the database structure:
     * reference relations with the same source and same name must have distinct positions
     */
    public function referencesAreDistinctlySorted(): Result
    {
        // TODO implement
        return new Result();
    }

    public function allNodesAreConnectedToARootNodePerSubgraph(): Result
    {
        $result = new Result();


        foreach ($this->findProjectedContentStreamLayers() as $contentStreamLayers) {
            foreach ($this->findProjectedDimensionSpacePoints() as $dimensionSpacePoint) {
                $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($dimensionSpacePoint);
                $nodeAggregateIdsInCyclesStatement = <<<SQL
                    WITH RECURSIVE subgraph AS (
                        SELECT
                            h.childnodeanchor
                        FROM
                            {$hierarchyRelationQuery->toSql()} h
                        WHERE
                            h.parentnodeanchor = :rootAnchorPoint
                        UNION
                         -- --------------------------------
                         -- RECURSIVE query: do one "child" query step
                         -- --------------------------------
                         SELECT
                            h.childnodeanchor
                         FROM
                            subgraph p
                         INNER JOIN {$hierarchyRelationQuery->toSql()} h
                            ON h.parentnodeanchor = p.childnodeanchor
                    )
                    SELECT nodeaggregateid FROM {$this->tableNames->node()} n
                    INNER JOIN {$hierarchyRelationQuery->toSql()} h
                        ON h.childnodeanchor = n.relationanchorpoint
                    WHERE
                        relationanchorpoint NOT IN (SELECT * FROM subgraph)
                SQL;

                try {
                    $nodeAggregateIdsInCycles = $this->dbal->fetchFirstColumn($nodeAggregateIdsInCyclesStatement, [
                        'rootAnchorPoint' => NodeRelationAnchorPoint::forRootEdge()->value,
                        ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                    ], [
                        ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                    ]);
                } catch (DBALException $e) {
                    throw new \RuntimeException(sprintf('Failed to load cyclic node relations: %s', $e->getMessage()), 1716493090, $e);
                }

                if (!empty($nodeAggregateIdsInCycles)) {
                    $result->addError(new Error(
                        'Subgraph defined by content stream ' . $contentStreamLayers->toDebugString()
                        . ' and dimension space point ' . $dimensionSpacePoint->toJson()
                        . ' is cyclic for node aggregates '
                        . implode(',', $nodeAggregateIdsInCycles),
                        self::ERROR_CODE_NODE_IS_DISCONNECTED_FROM_THE_ROOT
                    ));
                }
            }
        }

        return $result;
    }

    /**
     * There are two cases here:
     * a) The node has no ingoing hierarchy relations -> covered by allNodesCoverTheirOrigin
     * b) The node's ingoing hierarchy edges are detached from their parent -> covered by hierarchyIntegrityIsProvided
     */
    public function nonRootNodesHaveParents(): Result
    {
        // TODO implement
        return new Result();
    }

    public function nodeAggregateIdsAreUniquePerSubgraph(): Result
    {
        $result = new Result();

        foreach ($this->findProjectedContentStreamLayers() as $contentStreamLayers) {
            foreach ($this->findProjectedDimensionSpacePoints() as $dimensionSpacePoint) {
                $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($dimensionSpacePoint);
                $ambiguousNodeAggregatesStatement = <<<SQL
                    SELECT
                        n.nodeaggregateid, COUNT(n.relationanchorpoint)
                    FROM
                        {$this->tableNames->node()} n
                        INNER JOIN {$hierarchyRelationQuery->toSql()} h ON h.childnodeanchor = n.relationanchorpoint
                    GROUP BY
                        n.nodeaggregateid
                    HAVING
                        COUNT(DISTINCT(n.relationanchorpoint)) > 1
                SQL;
                try {
                    $ambiguousNodeAggregateRecords = $this->dbal->fetchAllAssociative($ambiguousNodeAggregatesStatement, [
                        ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                    ], [
                        ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                    ]);
                } catch (DBALException $e) {
                    throw new \RuntimeException(sprintf('Failed to load ambiguous node aggregates: %s', $e->getMessage()), 1716494110, $e);
                }
                foreach ($ambiguousNodeAggregateRecords as $ambiguousRecord) {
                    $result->addError(new Error(
                        'Node aggregate ' . $ambiguousRecord['nodeaggregateid']
                        . ' is ambiguous in content stream ' . $contentStreamLayers->toDebugString()
                        . ' and dimension space point ' . $dimensionSpacePoint->toJson(),
                        self::ERROR_CODE_AMBIGUOUS_NODE_AGGREGATE_IN_SUBGRAPH
                    ));
                }
            }
        }

        return $result;
    }

    public function allNodesHaveAtMostOneParentPerSubgraph(): Result
    {
        $result = new Result();

        foreach ($this->findProjectedContentStreamLayers() as $contentStreamLayers) {
            foreach ($this->findProjectedDimensionSpacePoints() as $dimensionSpacePoint) {
                $hierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers)->withDimensionSpacePoint($dimensionSpacePoint);
                $nodeRecordsWithMultipleParentsStatement = <<<SQL
                    SELECT
                        c.nodeaggregateid
                    FROM
                        {$this->tableNames->node()} c
                        INNER JOIN {$hierarchyRelationQuery->toSql()} h ON h.childnodeanchor = c.relationanchorpoint
                    GROUP BY
                        c.relationanchorpoint
                    HAVING
                        COUNT(DISTINCT(h.parentnodeanchor)) > 1
                SQL;
                try {
                    $nodeRecordsWithMultipleParents = $this->dbal->fetchAllAssociative($nodeRecordsWithMultipleParentsStatement, [
                        ...$hierarchyRelationQuery->getParameters()->toDbalValues(),
                    ], [
                        ...$hierarchyRelationQuery->getParameters()->toDbalTypes(),
                    ]);
                } catch (DBALException $e) {
                    throw new \RuntimeException(sprintf('Failed to load nodes with multiple parents: %s', $e->getMessage()), 1716494223, $e);
                }

                foreach ($nodeRecordsWithMultipleParents as $record) {
                    $result->addError(new Error(
                        'Node aggregate ' . $record['nodeaggregateid']
                        . ' has multiple parents in content stream ' . $contentStreamLayers->toDebugString()
                        . ' and dimension space point ' . $dimensionSpacePoint->toJson(),
                        self::ERROR_CODE_NODE_HAS_MULTIPLE_PARENTS
                    ));
                }
            }
        }

        return $result;
    }

    public function nodeAggregatesAreConsistentlyTypedPerContentStream(): Result
    {
        $result = new Result();
        foreach ($this->findProjectedContentStreamLayers() as $contentStreamLayers) {
            foreach (
                $this->findProjectedNodeAggregateIdsInContentStream(
                    $contentStreamLayers
                ) as $nodeAggregateId
            ) {
                $contentStreamHierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers);
                $nodeAggregatesStatement = <<<SQL
                    SELECT
                        DISTINCT n.nodetypename
                    FROM
                        {$this->tableNames->node()} n
                        INNER JOIN {$contentStreamHierarchyRelationQuery->toSql()} h ON h.childnodeanchor = n.relationanchorpoint
                    WHERE
                        n.nodeaggregateid = :nodeAggregateId
                SQL;
                try {
                    $nodeTypeNames = $this->dbal->fetchFirstColumn($nodeAggregatesStatement, [
                        'nodeAggregateId' => $nodeAggregateId->value,
                        ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalValues(),
                    ], [
                        ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalTypes(),
                    ]);
                } catch (DBALException $e) {
                    throw new \RuntimeException(sprintf('Failed to load node type names: %s', $e->getMessage()), 1716494446, $e);
                }

                if (count($nodeTypeNames) > 1) {
                    $result->addError(new Error(
                        'Node aggregate ' . $nodeAggregateId->value
                        . ' in content stream ' . $contentStreamLayers->toDebugString()
                        . ' is of ambiguous type ("' . implode('","', $nodeTypeNames) . '")',
                        self::ERROR_CODE_NODE_AGGREGATE_IS_AMBIGUOUSLY_TYPED
                    ));
                }
            }
        }

        return $result;
    }

    public function nodeAggregatesAreConsistentlyClassifiedPerContentStream(): Result
    {
        $result = new Result();

        foreach ($this->findProjectedContentStreamLayers() as $contentStreamLayers) {
            foreach (
                $this->findProjectedNodeAggregateIdsInContentStream(
                    $contentStreamLayers
                ) as $nodeAggregateId
            ) {
                $contentStreamHierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers);
                $nodeAggregatesStatement = <<<SQL
                    SELECT
                        DISTINCT n.classification
                    FROM
                        {$this->tableNames->node()} n
                        INNER JOIN {$contentStreamHierarchyRelationQuery->toSql()} h ON h.childnodeanchor = n.relationanchorpoint
                    WHERE
                        n.nodeaggregateid = :nodeAggregateId
                SQL;

                try {
                    $classifications = $this->dbal->fetchFirstColumn($nodeAggregatesStatement, [
                        'nodeAggregateId' => $nodeAggregateId->value,
                        ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalValues(),
                    ], [
                        ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalTypes(),
                    ]);
                } catch (DBALException $e) {
                    throw new \RuntimeException(sprintf('Failed to load node classifications: %s', $e->getMessage()), 1716494466, $e);
                }

                if (count($classifications) > 1) {
                    $result->addError(new Error(
                        'Node aggregate ' . $nodeAggregateId->value
                        . ' in content stream ' . $contentStreamLayers->toDebugString()
                        . ' is ambiguously classified ("' . implode('","', $classifications) . '")',
                        self::ERROR_CODE_NODE_AGGREGATE_IS_AMBIGUOUSLY_CLASSIFIED
                    ));
                }
            }
        }

        return $result;
    }

    public function childNodeCoverageIsASubsetOfParentNodeCoverage(): Result
    {
        $result = new Result();
        foreach ($this->findProjectedContentStreamLayers() as $contentStreamLayers) {
            $contentStreamHierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers);
            $excessivelyCoveringStatement = <<<SQL
                SELECT
                    n.nodeaggregateid, c.dimensionspacepointhash
                FROM
                    {$contentStreamHierarchyRelationQuery->toSql()} c
                    INNER JOIN {$this->tableNames->node()} n ON c.childnodeanchor = n.relationanchorpoint
                    LEFT JOIN {$contentStreamHierarchyRelationQuery->toSql()} p ON c.parentnodeanchor = p.childnodeanchor
                WHERE
                    c.dimensionspacepointhash = p.dimensionspacepointhash
                    AND p.childnodeanchor IS NULL
            SQL;
            try {
                $excessivelyCoveringNodeRecords = $this->dbal->fetchAllAssociative($excessivelyCoveringStatement, [
                    ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalValues()
                ], [
                    ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalTypes(),
                ]);
            } catch (DBALException $e) {
                throw new \RuntimeException(sprintf('Failed to load excessively covering nodes: %s', $e->getMessage()), 1716494618, $e);
            }
            foreach ($excessivelyCoveringNodeRecords as $excessivelyCoveringNodeRecord) {
                $result->addError(new Error(
                    'Node aggregate ' . $excessivelyCoveringNodeRecord['nodeaggregateid']
                    . ' in content stream ' . $contentStreamLayers->toDebugString()
                    . ' covers dimension space point hash ' . $excessivelyCoveringNodeRecord['dimensionspacepointhash']
                    . ' but its parent does not.',
                    self::ERROR_CODE_CHILD_NODE_COVERAGE_IS_NO_SUBSET_OF_PARENT_NODE_COVERAGE
                ));
            }
        }

        return $result;
    }

    public function allNodesCoverTheirOrigin(): Result
    {
        $result = new Result();
        foreach ($this->findProjectedContentStreamLayers() as $contentStreamLayers) {
            $contentStreamHierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers);
            $nodesWithMissingOriginCoverageStatement = <<<SQL
                SELECT
                    nodeaggregateid, origindimensionspacepointhash
                FROM
                    {$this->tableNames->node()} n
                    INNER JOIN {$contentStreamHierarchyRelationQuery->toSql()} h ON h.childnodeanchor = n.relationanchorpoint
                WHERE
                    nodeaggregateid NOT IN (
                        -- this query finds all nodes whose origin *IS COVERED* by an incoming hierarchy relation.
                        SELECT
                            n.nodeaggregateid
                        FROM
                            {$this->tableNames->node()} n
                            INNER JOIN {$contentStreamHierarchyRelationQuery->toSql()} p ON
                                p.childnodeanchor = n.relationanchorpoint
                                AND p.dimensionspacepointhash = n.origindimensionspacepointhash
                    )
                    AND classification != :rootClassification
            SQL;
            try {
                $nodeRecordsWithMissingOriginCoverage = $this->dbal->fetchAllAssociative($nodesWithMissingOriginCoverageStatement, [
                    'rootClassification' => NodeAggregateClassification::CLASSIFICATION_ROOT->value,
                    ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalValues(),
                ], [
                    ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalTypes(),
                ]);
            } catch (DBALException $e) {
                throw new \RuntimeException(sprintf('Failed to load nodes with missing origin coverage: %s', $e->getMessage()), 1716494752, $e);
            }

            foreach ($nodeRecordsWithMissingOriginCoverage as $nodeRecord) {
                $result->addError(new Error(
                    'Node aggregate ' . $nodeRecord['nodeaggregateid']
                    . ' in content stream ' . $contentStreamLayers->toDebugString()
                    . ' does not cover its origin dimension space point hash ' . $nodeRecord['origindimensionspacepointhash']
                    . '.',
                    self::ERROR_CODE_NODE_DOES_NOT_COVER_ITS_ORIGIN
                ));
            }
        }

        return $result;
    }

    /**
     * @return iterable<ContentStreamLayers>
     */
    private function findProjectedContentStreamLayers(): iterable
    {
        $contentStreamLayersStatement = <<<SQL
            SELECT contentstreamid, contentstreamlayer FROM {$this->tableNames->contentStreamLayer()}
        SQL;
        try {
            $contentStreamLayers = $this->dbal->fetchAllAssociative($contentStreamLayersStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load content stream ids: %s', $e->getMessage()), 1716494814, $e);
        }

        foreach (array_unique(array_column($contentStreamLayers, 'contentstreamid')) as $contentStreamId) {
            $items = [];
            foreach ($contentStreamLayers as $row) {
                if ($row['contentstreamid'] === $contentStreamId) {
                    $items[] = $row['contentstreamlayer'];
                }
            }
            yield ContentStreamLayers::fromArray($items);
        }
    }

    /**
     * Returns all projected dimension space points
     */
    private function findProjectedDimensionSpacePoints(): DimensionSpacePointSet
    {
        $dimensionSpacePointsStatement = <<<SQL
            SELECT dimensionspacepoint FROM {$this->tableNames->dimensionSpacePoints()}
        SQL;
        try {
            $dimensionSpacePoints = $this->dbal->fetchFirstColumn($dimensionSpacePointsStatement);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load dimension space points: %s', $e->getMessage()), 1716494888, $e);
        }
        return new DimensionSpacePointSet(array_map(DimensionSpacePoint::fromJsonString(...), $dimensionSpacePoints));
    }

    /**
     * @return array<NodeAggregateId>
     */
    protected function findProjectedNodeAggregateIdsInContentStream(
        ContentStreamLayers $contentStreamLayers,
    ): array {
        $contentStreamHierarchyRelationQuery = $this->subqueries->forHierarchyRelation($contentStreamLayers);
        $nodeAggregateIdsStatement = <<<SQL
            SELECT
                DISTINCT n.nodeaggregateid
            FROM
                {$this->tableNames->node()} n
                INNER JOIN {$contentStreamHierarchyRelationQuery->toSql()} h ON h.childnodeanchor = n.relationanchorpoint
        SQL;
        try {
            $nodeAggregateIds = $this->dbal->fetchFirstColumn($nodeAggregateIdsStatement, [
                ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalValues(),
            ], [
                ...$contentStreamHierarchyRelationQuery->getParameters()->toDbalTypes(),
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load node aggregate ids for content stream: %s', $e->getMessage()), 1716495988, $e);
        }
        return array_map(NodeAggregateId::fromString(...), $nodeAggregateIds);
    }

    private function allContentStreamHierarchiesSql(): string
    {
        /** See also {@see HierarchyRelationSubquery::toSql()} to select the hierarchies for a single content stream */
        return <<<SQL
        (SELECT
            h.*,
            readHierarchy.contentstreamid
        FROM {$this->tableNames->hierarchyRelation()} AS h
            JOIN (
                SELECT
                    l.contentstreamid,
                    hCandidates.id,
                    MAX(hCandidates.contentstreamlayer) AS contentstreamlayer
                FROM {$this->tableNames->contentStreamLayer()} AS l
                    JOIN {$this->tableNames->hierarchyRelation()} AS hCandidates
                        ON hCandidates.contentstreamlayer = l.contentstreamlayer
                GROUP BY
                    l.contentstreamid,
                    hCandidates.id
            ) readHierarchy
                ON h.id = readHierarchy.id AND h.contentstreamlayer = readHierarchy.contentstreamlayer
        )
        SQL;
    }
}
