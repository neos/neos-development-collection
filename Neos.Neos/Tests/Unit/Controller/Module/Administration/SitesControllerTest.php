<?php
namespace Neos\Neos\Tests\Unit\Controller\Module\Administration;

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
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Neos\Controller\Module\Administration\SitesController;
use Neos\Neos\Domain\Model\Domain;
use Neos\Neos\Domain\Model\Site;
use PHPUnit\Framework\Attributes\Test;

/**
 * Asserts that state changing actions of the {@see SitesController} reject safe HTTP methods,
 * because Flow only enforces CSRF protection for unsafe ones
 */
class SitesControllerTest extends UnitTestCase
{
    private SitesController $controller;

    private ActionResponse $response;

    protected function setUp(): void
    {
        $this->controller = new SitesController();
        $this->response = new ActionResponse();
        $this->inject($this->controller, 'request', ActionRequest::fromHttpRequest(new ServerRequest('GET', 'http://localhost/')));
        $this->inject($this->controller, 'response', $this->response);
    }

    #[Test]
    public function updateSiteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateSiteAction(
            $this->createMock(Site::class),
            'new-site-node-name'
        ));
    }

    #[Test]
    public function createSitePackageActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createSitePackageAction(
            'Vendor.Site',
            'SomeGenerator',
            'Some site'
        ));
    }

    #[Test]
    public function importSiteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->importSiteAction(
            'Vendor.Site'
        ));
    }

    #[Test]
    public function createSiteNodeActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createSiteNodeAction(
            'Vendor.Site',
            'Some site',
            'Vendor.Site:Document.HomePage'
        ));
    }

    #[Test]
    public function deleteSiteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteSiteAction(
            $this->createMock(Site::class)
        ));
    }

    #[Test]
    public function activateSiteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->activateSiteAction(
            $this->createMock(Site::class)
        ));
    }

    #[Test]
    public function deactivateSiteActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deactivateSiteAction(
            $this->createMock(Site::class)
        ));
    }

    #[Test]
    public function updateDomainActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateDomainAction(
            $this->createMock(Domain::class)
        ));
    }

    #[Test]
    public function createDomainActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createDomainAction(
            $this->createMock(Domain::class)
        ));
    }

    #[Test]
    public function deleteDomainActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteDomainAction(
            $this->createMock(Domain::class)
        ));
    }

    #[Test]
    public function activateDomainActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->activateDomainAction(
            $this->createMock(Domain::class)
        ));
    }

    #[Test]
    public function deactivateDomainActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deactivateDomainAction(
            $this->createMock(Domain::class)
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
