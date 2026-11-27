<?php
namespace Neos\Neos\Tests\Unit\Controller\Module\User;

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
use Neos\Neos\Controller\Module\User\UserSettingsController;
use Neos\Neos\Domain\Model\User;
use Neos\Party\Domain\Model\ElectronicAddress;

/**
 * Asserts that state changing actions of the {@see UserSettingsController} reject safe HTTP methods,
 * because Flow only enforces CSRF protection for unsafe ones
 */
class UserSettingsControllerTest extends UnitTestCase
{
    private UserSettingsController $controller;

    private ActionResponse $response;

    protected function setUp(): void
    {
        $this->controller = new UserSettingsController();
        $this->response = new ActionResponse();
        $this->inject($this->controller, 'request', ActionRequest::fromHttpRequest(new ServerRequest('GET', 'http://localhost/')));
        $this->inject($this->controller, 'response', $this->response);
    }

    /**
     * @test
     */
    public function updateActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAction(
            $this->createMock(User::class)
        ));
    }

    /**
     * @test
     */
    public function updateAccountActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->updateAccountAction(
            ['password', 'password']
        ));
    }

    /**
     * @test
     */
    public function createElectronicAddressActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->createElectronicAddressAction(
            $this->createMock(User::class),
            $this->createMock(ElectronicAddress::class)
        ));
    }

    /**
     * @test
     */
    public function deleteElectronicAddressActionRejectsGetRequests(): void
    {
        $this->assertActionIsRejected(fn () => $this->controller->deleteElectronicAddressAction(
            $this->createMock(User::class),
            $this->createMock(ElectronicAddress::class)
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
