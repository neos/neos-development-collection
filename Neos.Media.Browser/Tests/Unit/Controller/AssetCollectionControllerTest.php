<?php
namespace Neos\Media\Browser\Tests\Unit\Controller;

/*
 * This file is part of the Neos.Media.Browser package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use GuzzleHttp\Psr7\ServerRequest;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Media\Browser\Controller\AssetCollectionController;
use Neos\Media\Domain\Model\AssetCollection;

/**
 * Asserts that state changing actions of the {@see AssetCollectionController} reject safe HTTP methods,
 * because Flow only enforces CSRF protection for unsafe ones
 */
class AssetCollectionControllerTest extends UnitTestCase
{
    private AssetCollectionController $controller;

    private ActionResponse $response;

    protected function setUp(): void
    {
        $this->controller = new AssetCollectionController();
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
            'Some collection'
        ));
    }

    /**
     * @test
     */
    public function updateActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAction(
            $this->createMock(AssetCollection::class)
        ));
    }

    /**
     * @test
     */
    public function deleteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteAction(
            $this->createMock(AssetCollection::class)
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
