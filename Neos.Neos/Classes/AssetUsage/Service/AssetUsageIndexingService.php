<?php

declare(strict_types=1);

namespace Neos\Neos\AssetUsage\Service;

use Doctrine\ORM\ORMException;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\SerializedPropertyValues;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Exception\WorkspaceDoesNotExist;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyNames;
use Neos\ContentRepository\Core\SharedModel\Workspace\Workspace;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepository\Core\SharedModel\Workspace\Workspaces;
use Neos\Flow\Annotations\Scope;
use Neos\Media\Domain\Model\AssetInterface;
use Neos\Media\Domain\Model\AssetVariantInterface;
use Neos\Media\Domain\Model\ResourceBasedInterface;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Neos\AssetUsage\Domain\AssetUsage;
use Neos\Neos\AssetUsage\Domain\AssetUsageRepository;
use Neos\Neos\AssetUsage\Dto\AssetIdAndOriginalAssetId;
use Neos\Neos\AssetUsage\Dto\AssetIdsByProperty;

/**
 * The package stores the usage of an asset per node and property in a dimension space point. It only stores the usage
 * in the highest/base workspace (usually "live") as long as there are no changes in the same property in a
 * lower/dependent workspace (e.g. user workspace). This allows to get easily an answer to the following questions:
 *
 * 1. Which nodes do I need to edit, to remove all usages for a safe asset removal (Neos Asset Usage/Media Browser)
 * 2. Which cache entries do I need to flush on a change to an asset (this requires an additional traversal over all
 *    dependent workspaces).
 */
#[Scope("singleton")]
final class AssetUsageIndexingService
{
    /** @var array <string, string> */
    private array $originalAssetIdMappingRuntimeCache = [];

    public function __construct(
        private readonly AssetUsageRepository $assetUsageRepository,
        private readonly AssetRepository $assetRepository,
    ) {
    }

    /**
     * Updates the index for one node, based on its serialized property values.
     *
     * @param PropertyNames|null $affectedPropertyNames The properties to update; null for all properties of the node. Usages of other properties are left untouched.
     */
    public function updateIndex(
        ContentRepositoryId $contentRepositoryId,
        WorkspaceName $workspaceName,
        NodeAggregateId $nodeAggregateId,
        OriginDimensionSpacePoint $originDimensionSpacePoint,
        SerializedPropertyValues $propertyValues,
        ?PropertyNames $affectedPropertyNames,
        Workspaces $allWorkspaces
    ): void {
        if ($allWorkspaces->get($workspaceName) === null) {
            throw WorkspaceDoesNotExist::butWasSupposedTo($workspaceName);
        }

        $workspaceBases = $allWorkspaces->getBaseWorkspaces($workspaceName)->map(fn (Workspace $workspace) => $workspace->workspaceName);
        $workspaceDependents = $allWorkspaces->getDependantWorkspacesRecursively($workspaceName)->map(fn (Workspace $workspace) => $workspace->workspaceName);

        // 1. Get all asset usages of given node.
        $assetIdsByPropertyOfNode = $this->extractAssetIdsByProperty($propertyValues);

        // 2. Get all existing asset usages of ancestor workspaces, limited to the affected properties.
        $assetUsagesInAncestorWorkspaces = $this->assetUsageRepository->findUsageForNodeInWorkspaces($contentRepositoryId, $nodeAggregateId, $originDimensionSpacePoint, [$workspaceName, ...$workspaceBases]);
        if ($affectedPropertyNames !== null) {
            $affectedPropertyNamesLookup = [];
            foreach ($affectedPropertyNames as $propertyName) {
                $affectedPropertyNamesLookup[$propertyName->value] = true;
            }
            $assetUsagesInAncestorWorkspaces = array_values(array_filter(
                $assetUsagesInAncestorWorkspaces,
                fn (AssetUsage $assetUsage) => isset($affectedPropertyNamesLookup[$assetUsage->propertyName])
            ));
        }

        // 3a. Filter only asset usages of given node, which are NOT already in place in ancestor workspaces. This way we get new asset usages in this particular workspace.
        $propertiesAndAssetIdsNotExistingInAncestors = [];
        foreach ($assetIdsByPropertyOfNode as $propertyName => $assetIdAndOriginalAssetIds) {
            foreach ($assetIdAndOriginalAssetIds as $assetIdAndOriginalAssetId) {
                foreach ($assetUsagesInAncestorWorkspaces as $assetUsage) {
                    if (
                        $assetUsage->assetId === $assetIdAndOriginalAssetId->assetId
                        && $assetUsage->propertyName === $propertyName
                    ) {
                        // Found the asset usage in at least one ancestor workspace
                        continue 2;
                    }
                }
                $propertiesAndAssetIdsNotExistingInAncestors[$propertyName][] = $assetIdAndOriginalAssetId;
            }
        }
        $assetIdsByPropertyNotExistingInAncestors = new AssetIdsByProperty($propertiesAndAssetIdsNotExistingInAncestors);

        // 3b. Filter all asset usages, which are existing in ancestor workspaces, but not in current workspace anymore (e.g. asset removed from property).
        $removedPropertiesAndAssetIds = [];
        foreach ($assetUsagesInAncestorWorkspaces as $assetUsage) {
            $assetUsageFound = false;
            $removedAssetIds = [];
            foreach ($assetIdsByPropertyOfNode as $property => $assetIdAndOriginalAssetIds) {
                if ($assetUsage->propertyName === $property) {
                    foreach ($assetIdAndOriginalAssetIds as $assetIdAndOriginalAssetId) {
                        if (
                            $assetUsage->assetId === $assetIdAndOriginalAssetId->assetId
                        ) {
                            $assetUsageFound = true;
                            continue 2;
                        }
                    }
                    // No matching asset usage for the property found in the given node, but are existing in the ancestor workspaces.
                    $removedAssetIds[] = $assetUsage->assetId;
                }
            }
            // No asset usage for the property found in the given node, but are existing in the ancestor workspaces.
            if (!$assetUsageFound) {
                $removedAssetIds[] = $assetUsage->assetId;
            }
            $removedPropertiesAndAssetIds[$assetUsage->propertyName] = array_merge(
                $removedPropertiesAndAssetIds[$assetUsage->propertyName] ?? [],
                array_map(
                    fn ($removedAssetIds) => new AssetIdAndOriginalAssetId($removedAssetIds, $this->findOriginalAssetId($removedAssetIds)),
                    $removedAssetIds
                )
            );
        }
        $removedAssetIdsByProperty = new AssetIdsByProperty($removedPropertiesAndAssetIds);

        // 4. Actual execution to the index
        // 4a. Handle new asset usages
        foreach ($assetIdsByPropertyNotExistingInAncestors as $propertyName => $assetIdAndOriginalAssetIds) {
            /** @var AssetIdAndOriginalAssetId $assetIdAndOriginalAssetId */
            foreach ($assetIdAndOriginalAssetIds as $assetIdAndOriginalAssetId) {
                // Add usage to current workspace.
                $this->assetUsageRepository->addUsagesForNodeWithAssetOnProperty($contentRepositoryId, $workspaceName, $nodeAggregateId, $originDimensionSpacePoint, $propertyName, $assetIdAndOriginalAssetId->assetId, $assetIdAndOriginalAssetId->originalAssetId);
                // Cleanup: Remove asset usage on all dependent workspaces.
                $this->assetUsageRepository->removeAssetUsagesForNodeAggregateIdAndDimensionSpacePointWithAssetOnPropertyInWorkspaces(
                    $contentRepositoryId,
                    $nodeAggregateId,
                    $originDimensionSpacePoint->toDimensionSpacePoint(),
                    $propertyName,
                    $assetIdAndOriginalAssetId->assetId,
                    $workspaceDependents
                );
                // => During publish the asset usage moves from dependent workspace to base workspace.
            }
        }
        // 4b. Handle removed asset usages
        foreach ($removedAssetIdsByProperty as $propertyName => $assetIdAndOriginalAssetIds) {
            /** @var AssetIdAndOriginalAssetId $assetIdAndOriginalAssetId */
            foreach ($assetIdAndOriginalAssetIds as $assetIdAndOriginalAssetId) {
                $this->assetUsageRepository->removeAssetUsagesForNodeAggregateIdAndDimensionSpacePointWithAssetOnPropertyInWorkspaces(
                    $contentRepositoryId,
                    $nodeAggregateId,
                    $originDimensionSpacePoint->toDimensionSpacePoint(),
                    $propertyName,
                    $assetIdAndOriginalAssetId->assetId,
                    [$workspaceName]
                );
            }
        }
    }

    public function hasAssetReferences(SerializedPropertyValues $propertyValues): bool
    {
        foreach ($propertyValues as $propertyValue) {
            if ($this->extractAssetIds($propertyValue->value) !== []) {
                return true;
            }
        }
        return false;
    }

    public function updateDimensionSpacePointInIndex(ContentRepositoryId $contentRepositoryId, WorkspaceName $workspaceName, DimensionSpacePoint $source, DimensionSpacePoint $target): void
    {
        $this->assetUsageRepository->updateAssetUsageDimensionSpacePoint($contentRepositoryId, $workspaceName, $source, $target);
    }

    public function removeIndexForWorkspaceNameNodeAggregateIdAndDimensionSpacePoint(
        ContentRepositoryId $contentRepositoryId,
        WorkspaceName $workspaceName,
        NodeAggregateId $nodeAggregateId,
        DimensionSpacePoint $dimensionSpacePoint
    ): void {
        $this->assetUsageRepository->removeAssetUsagesOfWorkspaceWithAllProperties(
            $contentRepositoryId,
            $workspaceName,
            $nodeAggregateId,
            $dimensionSpacePoint
        );
    }

    public function removeIndexForWorkspace(
        ContentRepositoryId $contentRepositoryId,
        WorkspaceName $workspaceName
    ): void {
        $this->assetUsageRepository->removeAssetUsagesOfWorkspace($contentRepositoryId, $workspaceName);
    }

    public function pruneIndex(ContentRepositoryId $contentRepositoryId): void
    {
        $this->assetUsageRepository->removeAll($contentRepositoryId);
    }

    /**
     * Extracts the asset ids from the serialized property values, independent of the node type schema:
     * every string is scanned for "asset://" links, and every serialized object of a ResourceBasedInterface type
     * counts as an asset.
     */
    private function extractAssetIdsByProperty(SerializedPropertyValues $propertyValues): AssetIdsByProperty
    {
        /** @var array<string, array<AssetIdAndOriginalAssetId>> $assetIds */
        $assetIds = [];
        foreach ($propertyValues as $propertyName => $propertyValue) {
            $extractedAssetIds = array_values(array_unique($this->extractAssetIds($propertyValue->value)));
            if ($extractedAssetIds === []) {
                continue;
            }
            $assetIds[$propertyName] = array_map(
                fn ($assetId) => new AssetIdAndOriginalAssetId($assetId, $this->findOriginalAssetId($assetId)),
                $extractedAssetIds
            );
        }
        return new AssetIdsByProperty($assetIds);
    }

    /**
     * @return array<string>
     */
    private function extractAssetIds(mixed $value): array
    {
        if (is_string($value)) {
            preg_match_all('/asset:\/\/(?<assetId>[\w-]*)/i', $value, $matches, PREG_SET_ORDER);
            return array_map(static fn (array $match) => $match['assetId'], $matches);
        }
        if ($value instanceof \ArrayObject) {
            $value = $value->getArrayCopy();
        }
        if (!is_array($value)) {
            return [];
        }
        if (
            isset($value['__flow_object_type'], $value['__identifier'])
            && is_string($value['__flow_object_type'])
            && is_string($value['__identifier'])
            && is_a($value['__flow_object_type'], ResourceBasedInterface::class, true)
        ) {
            return [$value['__identifier']];
        }
        $assetIds = [];
        foreach ($value as $elementValue) {
            $assetIds[] = $this->extractAssetIds($elementValue);
        }
        return array_merge(...$assetIds);
    }

    private function findOriginalAssetId(string $assetId): ?string
    {
        if (!array_key_exists($assetId, $this->originalAssetIdMappingRuntimeCache)) {
            try {
                /** @var AssetInterface|null $asset */
                $asset = $this->assetRepository->findByIdentifier($assetId);
            } /** @noinspection PhpRedundantCatchClauseInspection */ catch (ORMException) {
                return null;
            }
            /** @phpstan-ignore-next-line */
            $this->originalAssetIdMappingRuntimeCache[$assetId] = $asset instanceof AssetVariantInterface ? $asset->getOriginalAsset()->getIdentifier() : null;
        }

        return $this->originalAssetIdMappingRuntimeCache[$assetId];
    }
}
