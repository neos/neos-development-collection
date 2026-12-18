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

use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Exception\InvalidArgumentException;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\ContentStreamLayer;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\NodeSortPath;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\TagSets;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Repository\TagSetsRepository;
use Neos\ContentGraph\DoctrineDbalAdapter\Tests\Behavior\Features\Bootstrap\Helpers\TestingNodeAggregateId;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTag;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Workspace\ContentStreamId;
use Neos\ContentRepository\TestSuite\Behavior\Features\Bootstrap\ProjectionIntegrityViolationDetectionTrait;
use PHPUnit\Framework\Assert;

/**
 * @internal custom illegal mutations for the Doctrine DBAL content graph adapter to make the projection integrity violation fail
 */
trait DoctrineDbalProjectionIntegrityViolatorTrait
{
    /**
     * @template T of object
     * @param class-string<T> $className
     *
     * @return T
     */
    abstract private function getObject(string $className): object;

    /**
     * @When the content stream :contentStreamId was removed without layer cleanup
     * @throws DBALException
     */
    public function theContentStreamWasRemovedWithoutLayerCleanup(string $contentStreamId): void
    {
        $this->dbal->delete($this->tableNames()->contentStream(), [
            'id' => $contentStreamId
        ]);

        $this->dbal->delete($this->tableNames()->contentStreamLayer(), [
            'contentStreamId' => $contentStreamId,
        ]);
    }

    /**
     * @When /^I remove the following subtree tag:$/
     * @param TableNode $payloadTable
     * @throws DBALException
     * @throws InvalidArgumentException
     */
    public function iRemoveTheFollowingSubtreeTag(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);
        $subtreeTagToRemove = SubtreeTag::fromString($dataset['subtreeTag']);
        $record = $this->transformDatasetToHierarchyRelationRecord($dataset);
        $tagSetsRepository = new TagSetsRepository($this->dbal, $this->tableNames());
        $tags = $tagSetsRepository->getTagsByTagSetId($record['tagsetid']);
        unset($record['tagsetid'], $record['sortpath'], $record['depth']);

        if (!array_key_exists($subtreeTagToRemove->value, $tags)) {
            throw new \RuntimeException(sprintf('Failed to remove subtree tag "%s" because that tag is not set', $subtreeTagToRemove->value), 1708618267);
        }
        unset($tags[$subtreeTagToRemove->value]);
        $this->dbal->update(
            $this->tableNames()->hierarchyRelation(),
            [
                'tagsetid' => $tagSetsRepository->findOrCreateTagSetId($tags),
            ],
            $record
        );
    }

    /**
     * @When /^I add the following hierarchy relation:$/
     * @throws DBALException
     */
    public function iAddTheFollowingHierarchyRelation(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);
        $record = $this->transformDatasetToHierarchyRelationRecord($dataset);
        $this->dbal->insert(
            $this->tableNames()->hierarchyRelation(),
            $record
        );
    }

    /**
     * @When /^I remove the following hierarchy relation:$/
     * @throws DBALException
     */
    public function iRemoveTheFollowingHierarchyRelation(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);
        $record = $this->transformDatasetToHierarchyRelationRecord($dataset);
        unset($record['sortpath'], $record['tagsetid'], $record['depth']);

        $this->dbal->delete(
            $this->tableNames()->hierarchyRelation(),
            $record
        );
    }

    /**
     * @When /^I change the following hierarchy relation's parent:$/
     * @throws DBALException
     */
    public function iChangeTheFollowingHierarchyRelationsParent(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);
        $record = $this->transformDatasetToHierarchyRelationRecord($dataset);
        unset($record['sortpath'], $record['tagsetid'], $record['depth']);

        $newParentHierarchyRelation = $this->findHierarchyRelationByIds(
            $this->requireSingleWriteLayer(
                ContentStreamId::fromString($dataset['contentStreamId'])
            ),
            DimensionSpacePoint::fromArray($dataset['dimensionSpacePoint']),
            NodeAggregateId::fromString($dataset['newParentNodeAggregateId'])
        );

        $this->dbal->update(
            $this->tableNames()->hierarchyRelation(),
            [
                'parentnodeanchor' => $newParentHierarchyRelation['childnodeanchor']
            ],
            $record
        );
    }

    /**
     * @When /^I change the following hierarchy relation's dimension space point hash:$/
     * @param TableNode $payloadTable
     * @throws DBALException
     */
    public function iChangeTheFollowingHierarchyRelationsDimensionSpacePointHash(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);
        $record = $this->transformDatasetToHierarchyRelationRecord($dataset);
        unset($record['sortpath'], $record['tagsetid'], $record['depth']);

        $this->dbal->update(
            $this->tableNames()->hierarchyRelation(),
            [
                'dimensionspacepointhash' => $dataset['newDimensionSpacePointHash']
            ],
            $record
        );
    }

    /**
     * @When /^I change the following hierarchy relation's tag set id:$/
     * @param TableNode $payloadTable
     * @throws DBALException
     */
    public function iChangeTheFollowingHierarchyRelationsTagSetId(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);
        $record = $this->transformDatasetToHierarchyRelationRecord($dataset);
        unset($record['sortpath'], $record['tagsetid'], $record['depth']);

        $this->dbal->update(
            $this->tableNames()->hierarchyRelation(),
            [
                'tagsetid' => $dataset['newTagSetId']
            ],
            $record
        );
    }

    /**
     * @When /^I change the following node's name:$/
     * @param TableNode $payloadTable
     * @throws DBALException
     */
    public function iChangeTheFollowingNodesName(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);

        $contentStreamLayer = $this->requireSingleWriteLayer(
            ContentStreamId::fromString($dataset['contentStreamId'])
        );

        $relationAnchorPoint = $this->dbal->executeQuery(
            'SELECT n.relationanchorpoint FROM ' . $this->tableNames()->node() . ' n
                JOIN ' . $this->tableNames()->hierarchyRelation() . ' h ON h.childnodeanchor = n.relationanchorpoint
                WHERE h.contentstreamlayer = :contentStreamLayer
                AND n.nodeaggregateId = :nodeAggregateId
                AND n.origindimensionspacepointhash = :originDimensionSpacePointHash',
            [
                'contentStreamLayer' => $contentStreamLayer->value,
                'nodeAggregateId' => $dataset['nodeAggregateId'],
                'originDimensionSpacePointHash' => OriginDimensionSpacePoint::fromArray($dataset['originDimensionSpacePoint'])->hash,
            ]
        )->fetchOne();

        $this->dbal->update(
            $this->tableNames()->node(),
            [
                'name' => $dataset['newName']
            ],
            [
                'relationanchorpoint' => $relationAnchorPoint
            ]
        );
    }

    /**
     * @When /^I set the following sortPath:$/
     * @param TableNode $payloadTable
     * @throws DBALException
     */
    public function iSetTheFollowingSortPath(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);
        $dimensionSpacePoint = DimensionSpacePoint::fromArray($dataset['dimensionSpacePoint']);
        $nodeSortPath = NodeSortPath::fromString($dataset['newSortPath']);

        $contentStreamLayer = $this->requireSingleWriteLayer(
            ContentStreamId::fromString($dataset['contentStreamId'])
        );

        $record = [
            'contentstreamlayer' => $contentStreamLayer->value,
            'dimensionspacepointhash' => $dimensionSpacePoint->hash,
            'childnodeanchor' => $this->findRelationAnchorPointByDataset($dataset)
        ];
        $this->dbal->update(
            $this->tableNames()->hierarchyRelation(),
            [
                'sortpath' => $nodeSortPath->value,
                'depth' => isset($dataset['newDepth']) ? (int)$dataset['newDepth'] : $nodeSortPath->getDepth()
            ],
            $record
        );
    }

    /**
     * @When /^I detach the following reference relation from its source:$/
     * @param TableNode $payloadTable
     * @throws DBALException
     */
    public function iDetachTheFollowingReferenceRelationFromItsSource(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);

        $this->dbal->update(
            $this->tableNames()->referenceRelation(),
            [
                'nodeanchorpoint' => 7777777
            ],
            $this->transformDatasetToReferenceRelationRecord($dataset)
        );
    }

    /**
     * @When /^I set the following reference position:$/
     * @param TableNode $payloadTable
     * @throws DBALException
     */
    public function iSetTheFollowingReferencePosition(TableNode $payloadTable): void
    {
        $dataset = $this->transformPayloadTableToDataset($payloadTable);

        $this->dbal->update(
            $this->tableNames()->referenceRelation(),
            [
                'position' => $dataset['newPosition']
            ],
            $this->transformDatasetToReferenceRelationRecord($dataset)
        );
    }

    private function transformDatasetToReferenceRelationRecord(array $dataset): array
    {
        return [
            'name' => $dataset['referenceName'],
            'nodeanchorpoint' => $this->findHierarchyRelationByIds(
                $this->requireSingleWriteLayer(
                    ContentStreamId::fromString($dataset['contentStreamId'])
                ),
                DimensionSpacePoint::fromArray($dataset['dimensionSpacePoint']),
                NodeAggregateId::fromString($dataset['sourceNodeAggregateId'])
            )['childnodeanchor'],
            'destinationnodeaggregateid' => $dataset['destinationNodeAggregateId']
        ];
    }

    private function transformDatasetToHierarchyRelationRecord(array $dataset): array
    {
        $dimensionSpacePoint = DimensionSpacePoint::fromArray($dataset['dimensionSpacePoint']);
        $parentNodeAggregateId = TestingNodeAggregateId::fromString($dataset['parentNodeAggregateId']);
        $childAggregateId = TestingNodeAggregateId::fromString($dataset['childNodeAggregateId']);
        $contentStreamLayer = $this->requireSingleWriteLayer(
            ContentStreamId::fromString($dataset['contentStreamId'])
        );

        $parentHierarchyRelation = $parentNodeAggregateId->isNonExistent()
            ? null
            : $this->findHierarchyRelationByIds(
                $contentStreamLayer,
                $dimensionSpacePoint,
                NodeAggregateId::fromString($dataset['parentNodeAggregateId'])
            );

        $childHierarchyRelation = $childAggregateId->isNonExistent()
            ? null
            : $this->findHierarchyRelationByIds(
                $contentStreamLayer,
                $dimensionSpacePoint,
                NodeAggregateId::fromString($dataset['childNodeAggregateId'])
            );
        $nodeSortPath = NodeSortPath::fromString($dataset['sortpath'] ?? ($parentHierarchyRelation !== null ? $parentHierarchyRelation['sortpath'] : 'a0'));

        return [
            'contentstreamlayer' => $contentStreamLayer->value,
            'dimensionspacepointhash' => $dimensionSpacePoint->hash,
            'parentnodeanchor' => $parentHierarchyRelation !== null ? $parentHierarchyRelation['childnodeanchor'] : 9999999,
            'childnodeanchor' => $childHierarchyRelation !== null ? $childHierarchyRelation['childnodeanchor'] : 8888888,
            'sortpath' => $nodeSortPath->value,
            'depth' => $nodeSortPath->getDepth(),
            'tagsetid' => $parentHierarchyRelation !== null ? (int)$parentHierarchyRelation['tagsetid'] : TagSets::EMPTY,
        ];
    }

    private function findRelationAnchorPointByDataset(array $dataset): int
    {
        $dimensionSpacePoint = DimensionSpacePoint::fromArray($dataset['originDimensionSpacePoint'] ?? $dataset['dimensionSpacePoint']);

        return $this->findHierarchyRelationByIds(
            $this->requireSingleWriteLayer(
                ContentStreamId::fromString($dataset['contentStreamId'])
            ),
            $dimensionSpacePoint,
            NodeAggregateId::fromString($dataset['nodeAggregateId'] ?? $dataset['childNodeAggregateId'])
        )['childnodeanchor'];
    }

    private function findHierarchyRelationByIds(
        ContentStreamLayer $contentStreamLayer,
        DimensionSpacePoint $dimensionSpacePoint,
        NodeAggregateId $nodeAggregateId,
    ): array {
        $nodeRecord = $this->dbal->executeQuery(
            'SELECT h.*
                FROM ' . $this->tableNames()->node() . ' n
                INNER JOIN ' . $this->tableNames()->hierarchyRelation() . ' h
                ON n.relationanchorpoint = h.childnodeanchor
                WHERE h.contentstreamlayer = :contentStreamLayer
                AND n.nodeaggregateid = :nodeAggregateId
                AND h.dimensionspacepointhash = :dimensionSpacePointHash',
            [
                'contentStreamLayer' => $contentStreamLayer->value,
                'dimensionSpacePointHash' => $dimensionSpacePoint->hash,
                'nodeAggregateId' => $nodeAggregateId->value
            ]
        )->fetchAssociative();
        if ($nodeRecord === false) {
            throw new \InvalidArgumentException(sprintf('Failed to find hierarchy relation for content stream "%s", dimension space point "%s" and node aggregate id "%s"', $contentStreamLayer->value, $dimensionSpacePoint->hash, $nodeAggregateId->value), 1708617712);
        }

        return $nodeRecord;
    }

    private function transformPayloadTableToDataset(TableNode $payloadTable): array
    {
        $result = [];
        foreach ($payloadTable as $row) {
            $result[$row['Key']] = \json_decode($row['Value'], true);
        }

        return $result;
    }

    private function requireSingleWriteLayer(ContentStreamId $contentStreamId): ContentStreamLayer
    {
        $contentStreamLayers = $this->contentStreamLayerFinder()->getContentStreamLayers($contentStreamId);

        if (!$contentStreamLayers->getWriteLayer()->equals($contentStreamLayers->getRootLayer())) {
            throw new \RuntimeException(sprintf('For testing a single write layer is currently only supported for modification. Got %s for content stream %s.', $contentStreamLayers->toDebugString(), $contentStreamId->value), 1776786186);
        }

        return $contentStreamLayers->getWriteLayer();
    }

    /**
     * DBAL Adapter specific assertion. The Error message strongly varies from adapter to adapter. Thus, we extend
     *
     * {@see ProjectionIntegrityViolationDetectionTrait::iExpectIntegrityViolationDetectionResultErrorNumberNToHaveCodeX} here.
     *
     * @Then I expect integrity violation detection result error number :errorNumber to have code :expectedErrorCode and message:
     * @param int $errorNumber
     * @param int $expectedErrorCode
     */
    public function iExpectIntegrityViolationDetectionResultErrorNumberNToHaveCodeXAndDbalAdapterMessage(int $errorNumber, int $expectedErrorCode, PyStringNode $message): void
    {
        $this->iExpectIntegrityViolationDetectionResultErrorNumberNToHaveCodeX($errorNumber, $expectedErrorCode);

        /** @var \Neos\Error\Messages\Error $error */
        $error = $this->lastIntegrityViolationDetectionResult->getErrors()[$errorNumber - 1];

        Assert::assertSame(
            $message->getRaw(),
            $error->render(),
            "[{$error->getCode()}] " . $error->render()
        );
    }
}
