<?php

/*
 * This file is part of the Neos.Workspace.Ui package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

declare(strict_types=1);

namespace Neos\Workspace\Ui\Tests\Unit\Controller;

use GuzzleHttp\Psr7\ServerRequest;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Neos\Domain\Model\WorkspaceDescription;
use Neos\Neos\Domain\Model\WorkspaceTitle;
use Neos\Workspace\Ui\Controller\WorkspaceController;
use PHPUnit\Framework\Attributes\Test;

/**
 * Asserts that state changing actions of the {@see WorkspaceController} reject safe HTTP methods,
 * because Flow only enforces CSRF protection for unsafe ones
 */
class WorkspaceControllerTest extends UnitTestCase
{
    private const NODE_ADDRESS = '{"contentRepositoryId":"default","workspaceName":"user-editor","dimensionSpacePoint":[],"aggregateId":"some-document"}';

    private WorkspaceController $controller;

    private ActionResponse $response;

    protected function setUp(): void
    {
        $this->controller = new WorkspaceController();
        $this->response = new ActionResponse();
        $this->inject($this->controller, 'request', ActionRequest::fromHttpRequest(new ServerRequest('GET', 'http://localhost/')));
        $this->inject($this->controller, 'response', $this->response);
    }

    #[Test]
    public function createActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createAction(
            WorkspaceTitle::fromString('Some workspace'),
            WorkspaceName::forLive(),
            WorkspaceDescription::createEmpty()
        ));
    }

    #[Test]
    public function updateActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAction(
            WorkspaceName::fromString('some-workspace'),
            WorkspaceTitle::fromString('Some workspace'),
            WorkspaceDescription::createEmpty()
        ));
    }

    #[Test]
    public function addWorkspaceRoleAssignmentActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->addWorkspaceRoleAssignmentAction(
            WorkspaceName::fromString('some-workspace'),
            'Neos.Neos:Editor',
            'GROUP',
            'MANAGER'
        ));
    }

    #[Test]
    public function deleteWorkspaceRoleAssignmentActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteWorkspaceRoleAssignmentAction(
            WorkspaceName::fromString('some-workspace'),
            'Neos.Neos:Editor',
            'GROUP'
        ));
    }

    #[Test]
    public function publishDocumentActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishDocumentAction(
            self::NODE_ADDRESS,
            WorkspaceName::fromString('user-editor')
        ));
    }

    #[Test]
    public function discardDocumentActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->discardDocumentAction(
            self::NODE_ADDRESS,
            WorkspaceName::fromString('user-editor')
        ));
    }

    #[Test]
    public function publishOrDiscardNodesActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishOrDiscardNodesAction(
            [self::NODE_ADDRESS],
            'discard',
            WorkspaceName::fromString('user-editor')
        ));
    }

    #[Test]
    public function publishWorkspaceActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->publishWorkspaceAction(
            WorkspaceName::fromString('user-editor')
        ));
    }

    #[Test]
    public function discardWorkspaceActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->discardWorkspaceAction(
            WorkspaceName::fromString('user-editor')
        ));
    }

    #[Test]
    public function rebaseActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->rebaseAction(
            WorkspaceName::fromString('user-editor'),
            false
        ));
    }

    #[Test]
    public function forcedRebaseActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->rebaseAction(
            WorkspaceName::fromString('user-editor'),
            true
        ));
    }

    private function assertActionIsRejected(\Closure $invokeAction): void
    {
        try {
            $invokeAction();
        } catch (StopActionException $exception) {
            self::assertSame(405, $exception->response->getStatusCode());
            return;
        }
        self::fail('The action was executed for a GET request');
    }
}
