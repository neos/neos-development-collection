<?php

declare(strict_types=1);

namespace Neos\Neos\AssetUsage;

use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentSubgraphInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindChildNodesFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\Exception\WorkspaceDoesNotExist;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Workspace\Workspace;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepository\Core\SharedModel\Workspace\Workspaces;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceStatus;
use Neos\Neos\AssetUsage\Service\AssetUsageIndexingService;
use Neos\Neos\PendingChangesProjection\ChangeFinder;

final readonly class AssetUsageIndexingProcessor
{
    public function __construct(
        private AssetUsageIndexingService $assetUsageIndexingService
    ) {
    }

    /**
     * @param callable(string $message):void|null $callback
     * @param bool $force Force the indexing processor to index also outdated workspaces with unpublished changes.
     */
    public function buildIndex(ContentRepository $contentRepository, NodeTypeName $nodeTypeName, bool $force = false, ?callable $callback = null): bool
    {
        $variationGraph = $contentRepository->getVariationGraph();

        $allWorkspaces = $contentRepository->findWorkspaces();
        $liveWorkspace = $allWorkspaces->get(WorkspaceName::forLive());
        if ($liveWorkspace === null) {
            throw WorkspaceDoesNotExist::butWasSupposedTo(WorkspaceName::forLive());
        }

        $workspacesDependingOnLive = $allWorkspaces->getDependantWorkspacesRecursively(WorkspaceName::forLive());

        $this->dispatchMessage($callback, sprintf('ContentRepository "%s"', $contentRepository->id->value));

        // Check workspaces first for their state and unpublished changes
        if ($force === false) {
            $dirtyWorkspacesWithUnpublishedChanges = [];
            /** @var Workspace $workspace */
            foreach ($workspacesDependingOnLive as $workspace) {
                if ($workspace->status === WorkspaceStatus::OUTDATED && $workspace->hasPublishableChanges() === true) {
                    $dirtyWorkspacesWithUnpublishedChanges[] = $workspace;
                }
            }

            if (count($dirtyWorkspacesWithUnpublishedChanges) > 0) {
                $this->dispatchMessage($callback, "\n!!! Some workspaces are not up to date and have additional unpublished changes. The indexing may produce false asset usages for these cases.");
                $this->dispatchMessage($callback, "\n!!! Please rebase the corresponding workspaces or publish all pending changes.\n./flow workspace:rebaseoutdated\n./flow workspace:publish <workspace>");
                $this->dispatchMessage($callback, "\nIf you still want to run the index, run it with the 'force' option.");
                $this->dispatchMessage($callback, sprintf("\nAffected Workspaces: \n%s\n", implode("\n", array_map(fn ($workspace) => "  - " . $workspace->workspaceName->value, $dirtyWorkspacesWithUnpublishedChanges))));
                return false;
            }
        }

        $this->assetUsageIndexingService->pruneIndex($contentRepository->id);

        // Live: index every node of the tree in its origin dimension space point
        $this->dispatchMessage($callback, sprintf('  Workspace: %s', $liveWorkspace->workspaceName->value));
        $liveContentGraph = $contentRepository->getContentGraph($liveWorkspace->workspaceName);
        $rootNodeAggregate = $liveContentGraph->findRootNodeAggregateByType($nodeTypeName);
        if ($rootNodeAggregate === null) {
            $this->dispatchMessage($callback, sprintf('    ERROR: %s', "Root node aggregate was not found."));
        } else {
            foreach ($variationGraph->getDimensionSpacePoints() as $dimensionSpacePoint) {
                $this->dispatchMessage($callback, sprintf('    DimensionSpacePoint: %s', $dimensionSpacePoint->toJson()));
                $subgraph = $liveContentGraph->getSubgraph($dimensionSpacePoint, VisibilityConstraints::createEmpty());
                foreach ($this->iterateNodesToIndex($subgraph, $rootNodeAggregate->nodeAggregateId) as $node) {
                    $this->updateIndexForNode($contentRepository, $node, $allWorkspaces);
                }
            }
        }

        // Dependent workspaces (base workspaces first): only the changed nodes, as all others are already indexed by their base workspace
        $changeFinder = $contentRepository->projectionState(ChangeFinder::class);
        /** @var Workspace $workspace */
        foreach ($workspacesDependingOnLive as $workspace) {
            $this->dispatchMessage($callback, sprintf('  Workspace: %s', $workspace->workspaceName->value));
            if (!$workspace->hasPublishableChanges()) {
                $this->dispatchMessage($callback, '    ... skipped, no changes to baseworkspace');
                continue;
            }
            $contentGraph = $contentRepository->getContentGraph($workspace->workspaceName);
            foreach ($changeFinder->findByContentStreamId($workspace->currentContentStreamId) as $change) {
                if (!$change->created && !$change->changed) {
                    continue;
                }
                // Node aggregate change and does not change any property
                if ($change->originDimensionSpacePoint === null) {
                    continue;
                }
                $node = $contentGraph
                    ->getSubgraph($change->originDimensionSpacePoint->toDimensionSpacePoint(), VisibilityConstraints::createEmpty())
                    ->findNodeById($change->nodeAggregateId);
                if ($node !== null) {
                    $this->updateIndexForNode($contentRepository, $node, $allWorkspaces);
                }
            }
        }
        return true;
    }

    private function iterateNodesToIndex(ContentSubgraphInterface $subgraph, NodeAggregateId $rootNodeAggregateId): iterable
    {
        $nodesToVisit = iterator_to_array($subgraph->findChildNodes($rootNodeAggregateId, FindChildNodesFilter::create()));
        while ($nodesToVisit !== []) {
            /** @var Node $node */
            $node = array_shift($nodesToVisit);
            if ($node->originDimensionSpacePoint->equals($node->dimensionSpacePoint)) {
                yield $node;
            }
            array_push($nodesToVisit, ...iterator_to_array($subgraph->findChildNodes($node->aggregateId, FindChildNodesFilter::create())));
        }
    }

    private function updateIndexForNode(ContentRepository $contentRepository, Node $node, Workspaces $allWorkspaces): void
    {
        $this->assetUsageIndexingService->updateIndex(
            $contentRepository->id,
            $node->workspaceName,
            $node->aggregateId,
            $node->originDimensionSpacePoint,
            $node->properties->serialized(),
            null,
            $allWorkspaces
        );
    }

    private function dispatchMessage(?callable $callback, string $value): void
    {
        if ($callback === null) {
            return;
        }

        $callback($value);
    }
}
