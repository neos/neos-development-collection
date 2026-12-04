<?php
namespace Neos\Neos\Tests\Unit\Controller\Module\Management;

/*
 * This file is part of the Neos.Neos package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use GuzzleHttp\Psr7\ServerRequest;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\NodeType;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Media\Domain\Model\Asset;
use Neos\Neos\Controller\Module\Management\WorkspacesController;
use PHPUnit\Framework\Attributes\Test;

/**
 * Testcase for the {@see WorkspacesController}
 */
class WorkspacesControllerTest extends UnitTestCase
{
    private WorkspacesController $controller;

    private ActionResponse $response;

    protected function setUp(): void
    {
        $this->controller = new WorkspacesController();
        $this->response = new ActionResponse();
        $this->inject($this->controller, 'request', ActionRequest::fromHttpRequest(new ServerRequest('GET', 'http://localhost/')));
        $this->inject($this->controller, 'response', $this->response);
    }

    #[Test]
    public function createActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createAction(
            'Some workspace',
            $this->createMock(Workspace::class),
            'shared'
        ));
    }

    #[Test]
    public function updateActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAction(
            $this->createMock(Workspace::class)
        ));
    }

    #[Test]
    public function deleteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteAction(
            $this->createMock(Workspace::class)
        ));
    }

    #[Test]
    public function rebaseAndRedirectActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->rebaseAndRedirectAction(
            $this->createMock(NodeInterface::class),
            $this->createMock(Workspace::class)
        ));
    }

    #[Test]
    public function publishNodeActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishNodeAction(
            $this->createMock(NodeInterface::class),
            $this->createMock(Workspace::class)
        ));
    }

    #[Test]
    public function discardNodeActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->discardNodeAction(
            $this->createMock(NodeInterface::class),
            $this->createMock(Workspace::class)
        ));
    }

    #[Test]
    public function publishOrDiscardNodesActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishOrDiscardNodesAction(
            [],
            'publish'
        ));
    }

    #[Test]
    public function publishWorkspaceActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishWorkspaceAction(
            $this->createMock(Workspace::class)
        ));
    }

    #[Test]
    public function discardWorkspaceActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->discardWorkspaceAction(
            $this->createMock(Workspace::class)
        ));
    }

    #[Test]
    public function renderContentChangesRendersAnAssetRemovedAsEmptyStringAsNoAsset(): void
    {
        $asset = $this->createMock(Asset::class);

        $contentChanges = $this->renderContentChangesOfFileProperty($asset, '');

        self::assertSame($asset, $contentChanges['file']['original']);
        self::assertNull($contentChanges['file']['changed']);
    }

    #[Test]
    public function renderContentChangesRendersAnOriginalEmptyStringAsNoAsset(): void
    {
        $asset = $this->createMock(Asset::class);

        $contentChanges = $this->renderContentChangesOfFileProperty('', $asset);

        self::assertNull($contentChanges['file']['original']);
        self::assertSame($asset, $contentChanges['file']['changed']);
    }

    private function renderContentChangesOfFileProperty(mixed $originalValue, mixed $changedValue): array
    {
        $nodeType = $this->createMock(NodeType::class);
        $nodeType->method('getDefaultValuesForProperties')->willReturn([]);
        $nodeType->method('getProperties')->willReturn([]);

        $changedNode = $this->createMock(NodeInterface::class);
        $changedNode->method('getNodeType')->willReturn($nodeType);
        $changedNode->method('getProperties')->willReturn(['file' => $changedValue]);

        $originalNode = $this->createMock(NodeInterface::class);
        $originalNode->method('getProperty')->with('file')->willReturn($originalValue);

        $controller = $this->getAccessibleMock(WorkspacesController::class, ['getOriginalNode']);
        $controller->method('getOriginalNode')->with($changedNode)->willReturn($originalNode);

        $contentChanges = $controller->_call('renderContentChanges', $changedNode);
        self::assertSame('asset', $contentChanges['file']['type'] ?? null);

        return $contentChanges;
    }

    private function assertActionIsRejected(\Closure $invokeAction): void
    {
        try {
            $invokeAction();
        } catch (StopActionException $exception) {
            self::assertSame(405, $this->response->getStatusCode());
            return;
        }
        self::fail('The action was executed for a GET request');
    }
}
