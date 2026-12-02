<?php

declare(strict_types=1);

namespace Neos\Neos\AssetUsage\CatchUpHook;

use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\EventStore\EventInterface;
use Neos\ContentRepository\Core\Feature\DimensionSpaceAdjustment\Event\DimensionSpacePointWasMoved;
use Neos\ContentRepository\Core\Feature\NodeCreation\Event\NodeAggregateWithNodeWasCreated;
use Neos\ContentRepository\Core\Feature\NodeModification\Event\NodePropertiesWereSet;
use Neos\ContentRepository\Core\Feature\NodeRemoval\Event\NodeAggregateWasRemoved;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodeGeneralizationVariantWasCreated;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodePeerVariantWasCreated;
use Neos\ContentRepository\Core\Feature\NodeVariation\Event\NodeSpecializationVariantWasCreated;
use Neos\ContentRepository\Core\Feature\WorkspaceCreation\Event\RootWorkspaceWasCreated;
use Neos\ContentRepository\Core\Feature\WorkspaceCreation\Event\WorkspaceWasCreated;
use Neos\ContentRepository\Core\Feature\WorkspaceModification\Event\WorkspaceBaseWorkspaceWasChanged;
use Neos\ContentRepository\Core\Feature\WorkspaceModification\Event\WorkspaceWasRemoved;
use Neos\ContentRepository\Core\Feature\WorkspacePublication\Event\WorkspaceWasDiscarded;
use Neos\ContentRepository\Core\Feature\WorkspacePublication\Event\WorkspaceWasPartiallyDiscarded;
use Neos\ContentRepository\Core\Feature\WorkspacePublication\Event\WorkspaceWasPartiallyPublished;
use Neos\ContentRepository\Core\Feature\WorkspacePublication\Event\WorkspaceWasPublished;
use Neos\ContentRepository\Core\Feature\WorkspaceRebase\Event\WorkspaceWasRebased;
use Neos\ContentRepository\Core\Projection\CatchUpHook\CatchUpHookInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentGraphReadModelInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindDescendantNodesFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepository\Core\SharedModel\Workspace\Workspaces;
use Neos\ContentRepository\Core\Subscription\SubscriptionStatus;
use Neos\EventStore\Model\EventEnvelope;
use Neos\Neos\AssetUsage\Service\AssetUsageIndexingService;

/**
 * @internal
 */
final class AssetUsageCatchUpHook implements CatchUpHookInterface
{
    /**
     * Runtime cache of all workspaces; reset at the start of each catch-up and on every event changing the workspace hierarchy
     */
    private ?Workspaces $workspaces = null;

    public function __construct(
        private readonly ContentRepositoryId $contentRepositoryId,
        private readonly ContentGraphReadModelInterface $contentGraphReadModel,
        private readonly AssetUsageIndexingService $assetUsageIndexingService
    ) {
    }

    public function onBeforeCatchUp(SubscriptionStatus $subscriptionStatus): void
    {
        $this->resetWorkspaces();
        if ($subscriptionStatus === SubscriptionStatus::BOOTING) {
            $this->assetUsageIndexingService->pruneIndex($this->contentRepositoryId);
        }
    }

    public function onBeforeEvent(EventInterface $eventInstance, EventEnvelope $eventEnvelope): void
    {
        match ($eventInstance::class) {
            NodeAggregateWasRemoved::class => $this->removeNodes($eventInstance->getWorkspaceName(), $eventInstance->nodeAggregateId, $eventInstance->affectedCoveredDimensionSpacePoints),
            default => null
        };
    }

    public function onAfterEvent(EventInterface $eventInstance, EventEnvelope $eventEnvelope): void
    {
        // The workspaces are read joined with their current content stream, so a workspace whose content stream is missing
        // (e.g. pruned from the event store) is not listed until it gets a new one. Reset on every content stream switch.
        if (
            $eventInstance instanceof WorkspaceWasRebased
            || $eventInstance instanceof WorkspaceWasPublished
            || $eventInstance instanceof WorkspaceWasPartiallyPublished
            || $eventInstance instanceof WorkspaceWasDiscarded
            || $eventInstance instanceof WorkspaceWasPartiallyDiscarded
        ) {
            $this->resetWorkspaces();
        }

        // Note that we don't need to update the index for WorkspaceWasPublished, as the published events are applied to the base workspace and then clean up the previous usages in nested workspaces
        match ($eventInstance::class) {
            NodeAggregateWithNodeWasCreated::class => $this->createNode($eventInstance),
            NodePropertiesWereSet::class => $this->setNodeProperties($eventInstance),
            NodePeerVariantWasCreated::class => $this->updateNode($eventInstance->getWorkspaceName(), $eventInstance->nodeAggregateId, $eventInstance->peerOrigin),
            NodeGeneralizationVariantWasCreated::class => $this->updateNode($eventInstance->getWorkspaceName(), $eventInstance->nodeAggregateId, $eventInstance->generalizationOrigin),
            NodeSpecializationVariantWasCreated::class => $this->updateNode($eventInstance->getWorkspaceName(), $eventInstance->nodeAggregateId, $eventInstance->specializationOrigin),
            WorkspaceWasDiscarded::class => $this->discardWorkspace($eventInstance->getWorkspaceName()),
            DimensionSpacePointWasMoved::class => $this->updateDimensionSpacePoint($eventInstance->getWorkspaceName(), $eventInstance->source, $eventInstance->target),
            // because we don't know which changes were discarded in a conflict, we discard all changes and will build up the index on succeeding calls (with the kept reapplied events)
            WorkspaceWasRebased::class => $eventInstance->hasSkippedEvents() && $this->discardWorkspace($eventInstance->getWorkspaceName()),
            RootWorkspaceWasCreated::class,
            WorkspaceWasCreated::class,
            WorkspaceWasRemoved::class,
            WorkspaceBaseWorkspaceWasChanged::class => $this->resetWorkspaces(),
            default => null
        };
    }

    public function onAfterBatchCompleted(): void
    {
    }

    public function onAfterCatchUp(): void
    {
    }

    private function createNode(NodeAggregateWithNodeWasCreated $event): void
    {
        // A new node aggregate has no usages yet, so without any asset reference there is nothing to do
        if (!$this->assetUsageIndexingService->hasAssetReferences($event->initialPropertyValues)) {
            return;
        }
        $this->assetUsageIndexingService->updateIndex(
            $this->contentRepositoryId,
            $event->getWorkspaceName(),
            $event->nodeAggregateId,
            $event->originDimensionSpacePoint,
            $event->initialPropertyValues,
            null,
            $this->getWorkspaces()
        );
    }

    private function setNodeProperties(NodePropertiesWereSet $event): void
    {
        $this->assetUsageIndexingService->updateIndex(
            $this->contentRepositoryId,
            $event->getWorkspaceName(),
            $event->nodeAggregateId,
            $event->originDimensionSpacePoint,
            $event->propertyValues,
            $event->propertyValues->getPropertyNames()->merge($event->propertiesToUnset),
            $this->getWorkspaces()
        );
    }

    private function updateNode(WorkspaceName $workspaceName, NodeAggregateId $nodeAggregateId, OriginDimensionSpacePoint $originDimensionSpacePoint): void
    {
        $contentGraph = $this->contentGraphReadModel->getContentGraph($workspaceName);
        $node = $contentGraph->getSubgraph($originDimensionSpacePoint->toDimensionSpacePoint(), VisibilityConstraints::createEmpty())->findNodeById($nodeAggregateId);

        if ($node === null) {
            // Node not found, nothing to do here.
            return;
        }

        $this->assetUsageIndexingService->updateIndex(
            $this->contentRepositoryId,
            $workspaceName,
            $nodeAggregateId,
            $originDimensionSpacePoint,
            $node->properties->serialized(),
            null,
            $this->getWorkspaces()
        );
    }

    private function getWorkspaces(): Workspaces
    {
        return $this->workspaces ??= $this->contentGraphReadModel->findWorkspaces();
    }

    private function resetWorkspaces(): void
    {
        $this->workspaces = null;
    }

    private function removeNodes(WorkspaceName $workspaceName, NodeAggregateId $nodeAggregateId, DimensionSpacePointSet $dimensionSpacePoints): void
    {
        $contentGraph = $this->contentGraphReadModel->getContentGraph($workspaceName);

        foreach ($dimensionSpacePoints as $dimensionSpacePoint) {
            $this->assetUsageIndexingService->removeIndexForWorkspaceNameNodeAggregateIdAndDimensionSpacePoint(
                $this->contentRepositoryId,
                $workspaceName,
                $nodeAggregateId,
                $dimensionSpacePoint
            );

            $subgraph = $contentGraph->getSubgraph($dimensionSpacePoint, VisibilityConstraints::createEmpty());
            $descendants = $subgraph->findDescendantNodes($nodeAggregateId, FindDescendantNodesFilter::create());

            /** @var Node $descendant */
            foreach ($descendants as $descendant) {
                $this->assetUsageIndexingService->removeIndexForWorkspaceNameNodeAggregateIdAndDimensionSpacePoint(
                    $this->contentRepositoryId,
                    $descendant->workspaceName,
                    $descendant->aggregateId,
                    $descendant->dimensionSpacePoint
                );
            }
        }
    }

    private function discardWorkspace(WorkspaceName $workspaceName): void
    {
        $this->assetUsageIndexingService->removeIndexForWorkspace($this->contentRepositoryId, $workspaceName);
    }

    private function updateDimensionSpacePoint(WorkspaceName $workspaceName, DimensionSpacePoint $source, DimensionSpacePoint $target): void
    {
        $this->assetUsageIndexingService->updateDimensionSpacePointInIndex($this->contentRepositoryId, $workspaceName, $source, $target);
    }
}
