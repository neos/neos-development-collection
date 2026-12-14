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
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Workspace\Ui\Controller\RestoreController;
use PHPUnit\Framework\Attributes\Test;

/**
 * Asserts that state changing actions of the {@see RestoreController} reject safe HTTP methods,
 * because Flow only enforces CSRF protection for unsafe ones
 */
class RestoreControllerTest extends UnitTestCase
{
    private RestoreController $controller;

    protected function setUp(): void
    {
        $this->controller = new RestoreController();
        $this->inject($this->controller, 'request', ActionRequest::fromHttpRequest(new ServerRequest('GET', 'http://localhost/')));
        $this->inject($this->controller, 'response', new ActionResponse());
    }

    #[Test]
    public function restoreNodeActionRejectsGetRequests(): void
    {
        try {
            $this->controller->restoreNodeAction(
                WorkspaceName::fromString('user-editor'),
                NodeAggregateId::fromString('some-removed-node')
            );
        } catch (StopActionException $exception) {
            self::assertSame(405, $exception->response->getStatusCode());
            return;
        }
        self::fail('The action was executed for a GET request');
    }
}
