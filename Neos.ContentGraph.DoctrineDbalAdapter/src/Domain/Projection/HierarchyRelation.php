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
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Repository\DimensionSpacePointsRepository;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;

/**
 * The active record for reading and writing hierarchy relations from and to the database
 *
 * @internal
 */
final readonly class HierarchyRelation
{
    public function __construct(
        public HierarchyRelationId $hierarchyRelationId,
        public ContentStreamLayer $contentStreamLayer,
        public NodeRelationAnchorPoint $parentNodeAnchor,
        public NodeRelationAnchorPoint $childNodeAnchor,
        public DimensionSpacePoint $dimensionSpacePoint,
        public NodeSortPath $sortPath,
        /** {@see TagSets} */
        public int $tagSetId,
    ) {
    }

    public function with(
        ?HierarchyRelationId $hierarchyRelationId = null,
        ?NodeRelationAnchorPoint $parentNodeAnchor = null,
        ?NodeRelationAnchorPoint $childNodeAnchor = null,
        ?ContentStreamLayer $contentStreamLayer = null,
        ?DimensionSpacePoint $dimensionSpacePoint = null,
        ?NodeSortPath $sortPath = null,
        ?int $tagSetId = null,
    ): self {
        return new self(
            hierarchyRelationId: $hierarchyRelationId ?? $this->hierarchyRelationId,
            contentStreamLayer: $contentStreamLayer ?? $this->contentStreamLayer,
            parentNodeAnchor: $parentNodeAnchor ?? $this->parentNodeAnchor,
            childNodeAnchor: $childNodeAnchor ?? $this->childNodeAnchor,
            dimensionSpacePoint: $dimensionSpacePoint ?? $this->dimensionSpacePoint,
            sortPath: $sortPath ?? $this->sortPath,
            tagSetId: $tagSetId ?? $this->tagSetId,
        );
    }

    public function addToDatabase(Connection $databaseConnection, ContentGraphTableNames $tableNames): void
    {
        $dimensionSpacePoints = new DimensionSpacePointsRepository($databaseConnection, $tableNames);
        $dimensionSpacePoints->insertDimensionSpacePoint($this->dimensionSpacePoint);
        try {
            $databaseConnection->insert($tableNames->hierarchyRelation(), [
                'id' => $this->hierarchyRelationId->value,
                'parentnodeanchor' => $this->parentNodeAnchor->value,
                'childnodeanchor' => $this->childNodeAnchor->value,
                'contentstreamlayer' => $this->contentStreamLayer->value,
                'dimensionspacepointhash' => $this->dimensionSpacePoint->hash,
                'sortpath' => $this->sortPath->value,
                'depth' => $this->sortPath->getDepth(),
                'tagsetid' => $this->tagSetId,
            ]);
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to add hierarchy relation to database: %s', $e->getMessage()), 1716484789, $e);
        }
    }

    public function removeFromDatabase(Connection $databaseConnection, ContentGraphTableNames $tableNames): void
    {
        try {
            $databaseConnection->delete($tableNames->hierarchyRelation(), $this->getDatabaseId());
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to remove hierarchy relation from database: %s', $e->getMessage()), 1716484823, $e);
        }
    }

    public function assignNewChildNode(
        NodeRelationAnchorPoint $childAnchorPoint,
        Connection $databaseConnection,
        ContentGraphTableNames $tableNames
    ): void {
        try {
            $databaseConnection->update(
                $tableNames->hierarchyRelation(),
                [
                    'childnodeanchor' => $childAnchorPoint->value
                ],
                $this->getDatabaseId()
            );
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to update hierarchy relation: %s', $e->getMessage()), 1716484843, $e);
        }
    }

    public function assignNewParentNode(
        NodeRelationAnchorPoint $parentAnchorPoint,
        ?NodeSortPath $sortPath,
        Connection $databaseConnection,
        ContentGraphTableNames $tableNames,
        ?int $tagSetId = null,
    ): void {
        $data = [
            'parentnodeanchor' => $parentAnchorPoint->value
        ];
        if ($sortPath !== null) {
            $data['sortpath'] = $sortPath->value;
            $data['depth'] = $sortPath->getDepth();
        }
        if ($tagSetId !== null) {
            $data['tagsetid'] = $tagSetId;
        }
        try {
            $databaseConnection->update(
                $tableNames->hierarchyRelation(),
                $data,
                $this->getDatabaseId()
            );
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to update hierarchy relation: %s', $e->getMessage()), 1716478609, $e);
        }
    }

    public function assignNewSortPath(NodeSortPath $sortPath, Connection $databaseConnection, ContentGraphTableNames $tableNames): void
    {
        try {
            $databaseConnection->update(
                $tableNames->hierarchyRelation(),
                [
                    'sortpath' => $sortPath->value,
                    'depth' => $sortPath->getDepth()
                ],
                $this->getDatabaseId()
            );
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to update hierarchy relation: %s', $e->getMessage()), 1716485014, $e);
        }
    }

    public function assignNewTagSetId(int $tagSetId, Connection $databaseConnection, ContentGraphTableNames $tableNames): void
    {
        try {
            $databaseConnection->update(
                $tableNames->hierarchyRelation(),
                [
                    'tagsetid' => $tagSetId,
                ],
                $this->getDatabaseId()
            );
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to update tag set of hierarchy relation: %s', $e->getMessage()), 1794399201, $e);
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function getDatabaseId(): array
    {
        if (!$this->hierarchyRelationId->value) {
            throw new \RuntimeException(sprintf('Hierarchy relation was not created in the database and does not have an id: %s', json_encode([
                'parentnodeanchor' => $this->parentNodeAnchor->value,
                'childnodeanchor' => $this->childNodeAnchor->value,
                'contentstreamlayer' => $this->contentStreamLayer->value,
                'dimensionspacepointhash' => $this->dimensionSpacePoint->hash
            ])), 1775979706);
        }
        return [
            'id' => $this->hierarchyRelationId->value,
            'contentstreamlayer' => $this->contentStreamLayer->value,
        ];
    }
}
