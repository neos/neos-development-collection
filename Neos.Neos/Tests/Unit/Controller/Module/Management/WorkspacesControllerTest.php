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
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Neos\Controller\Module\Management\WorkspacesController;

/**
 * Asserts that state changing actions of the {@see WorkspacesController} reject safe HTTP methods,
 * because Flow only enforces CSRF protection for unsafe ones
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

    /**
     * @test
     */
    public function createActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createAction(
            'Some workspace',
            $this->createMock(Workspace::class),
            'shared'
        ));
    }

    /**
     * @test
     */
    public function updateActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAction(
            $this->createMock(Workspace::class)
        ));
    }

    /**
     * @test
     */
    public function deleteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteAction(
            $this->createMock(Workspace::class)
        ));
    }

    /**
     * @test
     */
    public function rebaseAndRedirectActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->rebaseAndRedirectAction(
            $this->createMock(NodeInterface::class),
            $this->createMock(Workspace::class)
        ));
    }

    /**
     * @test
     */
    public function publishNodeActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishNodeAction(
            $this->createMock(NodeInterface::class),
            $this->createMock(Workspace::class)
        ));
    }

    /**
     * @test
     */
    public function discardNodeActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->discardNodeAction(
            $this->createMock(NodeInterface::class),
            $this->createMock(Workspace::class)
        ));
    }

    /**
     * @test
     */
    public function publishOrDiscardNodesActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishOrDiscardNodesAction(
            [],
            'publish'
        ));
    }

    /**
     * @test
     */
    public function publishWorkspaceActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishWorkspaceAction(
            $this->createMock(Workspace::class)
        ));
    }

    /**
     * @test
     */
    public function discardWorkspaceActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->discardWorkspaceAction(
            $this->createMock(Workspace::class)
        ));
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
