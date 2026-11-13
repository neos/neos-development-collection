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
use Neos\Flow\ResourceManagement\PersistentResource;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Media\Browser\Controller\AssetController;
use Neos\Media\Domain\Model\Asset;
use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Model\Tag;

/**
 * Asserts that state changing actions of the {@see AssetController} reject safe HTTP methods,
 * because Flow only enforces CSRF protection for unsafe ones
 */
class AssetControllerTest extends UnitTestCase
{
    private AssetController $controller;

    private ActionResponse $response;

    protected function setUp(): void
    {
        $this->controller = new AssetController();
        $this->response = new ActionResponse();
        $this->inject($this->controller, 'request', ActionRequest::fromHttpRequest(new ServerRequest('GET', 'http://localhost/')));
        $this->inject($this->controller, 'response', $this->response);
    }

    /**
     * @test
     */
    public function createVariantsActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createVariantsAction(
            'neos',
            'some-asset-proxy-identifier',
            'index'
        ));
    }

    /**
     * @test
     */
    public function updateActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAction(
            $this->createMock(Asset::class)
        ));
    }

    /**
     * @test
     */
    public function createActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createAction(
            $this->createMock(Asset::class)
        ));
    }

    /**
     * @test
     */
    public function uploadActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->uploadAction(
            $this->createMock(Asset::class)
        ));
    }

    /**
     * @test
     */
    public function tagAssetActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->tagAssetAction(
            $this->createMock(Asset::class),
            $this->createMock(Tag::class)
        ));
    }

    /**
     * @test
     */
    public function addAssetToCollectionActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->addAssetToCollectionAction(
            $this->createMock(Asset::class),
            $this->createMock(AssetCollection::class)
        ));
    }

    /**
     * @test
     */
    public function deleteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteAction(
            $this->createMock(Asset::class)
        ));
    }

    /**
     * @test
     */
    public function updateAssetResourceActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAssetResourceAction(
            $this->createMock(Asset::class),
            $this->createMock(PersistentResource::class)
        ));
    }

    /**
     * @test
     */
    public function createTagActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createTagAction(
            'Some tag'
        ));
    }

    /**
     * @test
     */
    public function updateTagActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateTagAction(
            $this->createMock(Tag::class)
        ));
    }

    /**
     * @test
     */
    public function deleteTagActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteTagAction(
            $this->createMock(Tag::class)
        ));
    }

    /**
     * @test
     */
    public function createAssetCollectionActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createAssetCollectionAction(
            'Some collection'
        ));
    }

    /**
     * @test
     */
    public function updateAssetCollectionActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAssetCollectionAction(
            $this->createMock(AssetCollection::class)
        ));
    }

    /**
     * @test
     */
    public function deleteAssetCollectionActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteAssetCollectionAction(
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
