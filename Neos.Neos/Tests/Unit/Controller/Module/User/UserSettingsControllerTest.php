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

use Doctrine\Common\Collections\ArrayCollection;
use GuzzleHttp\Psr7\ServerRequest;
use Neos\Flow\I18n\Translator;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Security\Account;
use Neos\Flow\Security\Exception\AccessDeniedException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Neos\Controller\Module\User\UserSettingsController;
use Neos\Neos\Domain\Model\User;
use Neos\Neos\Domain\Service\UserService;
use Neos\Party\Domain\Model\ElectronicAddress;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Asserts that the actions of the {@see UserSettingsController} only operate on the current user
 * and that state changing actions reject safe HTTP methods, because Flow only enforces CSRF
 * protection for unsafe ones
 */
class UserSettingsControllerTest extends UnitTestCase
{
    /** @var UserSettingsController&MockObject */
    private $controller;

    /** @var UserService&MockObject */
    private $userService;

    /** @var User&MockObject */
    private $currentUser;

    /** @var User&MockObject */
    private $otherUser;

    /** @var ElectronicAddress */
    private $ownElectronicAddress;

    /** @var Account */
    private $ownAccount;

    /** @var ActionResponse */
    private $response;

    protected function setUp(): void
    {
        $this->controller = $this->getMockBuilder(UserSettingsController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['addFlashMessage', 'redirect', 'forward'])
            ->getMock();

        $this->userService = $this->createMock(UserService::class);
        $translator = $this->createMock(Translator::class);
        $translator->method('translateById')->willReturn('translated');

        $this->ownElectronicAddress = new ElectronicAddress();
        $this->ownAccount = new Account();
        $this->currentUser = $this->createMock(User::class);
        $this->currentUser->method('getElectronicAddresses')->willReturn(new ArrayCollection([$this->ownElectronicAddress]));
        $this->currentUser->method('getAccounts')->willReturn(new ArrayCollection([$this->ownAccount]));
        $this->otherUser = $this->createMock(User::class);

        $this->response = new ActionResponse();

        $this->inject($this->controller, 'userService', $this->userService);
        $this->inject($this->controller, 'translator', $translator);
        $this->inject($this->controller, 'currentUser', $this->currentUser);
        $this->inject($this->controller, 'response', $this->response);
        $this->useHttpMethod('POST');
    }

    /**
     * @test
     */
    public function updateActionDeniesAnotherUser(): void
    {
        $this->userService->expects(self::never())->method('updateUser');
        $this->expectException(AccessDeniedException::class);
        $this->controller->updateAction($this->otherUser);
    }

    /**
     * @test
     */
    public function updateActionUpdatesCurrentUser(): void
    {
        $this->userService->expects(self::once())->method('updateUser')->with($this->currentUser);
        $this->controller->updateAction($this->currentUser);
    }

    /**
     * @test
     */
    public function createElectronicAddressActionAddsAddressToCurrentUser(): void
    {
        $electronicAddress = new ElectronicAddress();
        $this->currentUser->expects(self::once())->method('addElectronicAddress')->with($electronicAddress);
        $this->userService->expects(self::once())->method('updateUser')->with($this->currentUser);
        $this->controller->createElectronicAddressAction($electronicAddress);
    }

    /**
     * @test
     */
    public function deleteElectronicAddressActionDeniesAddressNotOwnedByCurrentUser(): void
    {
        $this->currentUser->expects(self::never())->method('removeElectronicAddress');
        $this->userService->expects(self::never())->method('updateUser');
        $this->expectException(AccessDeniedException::class);
        $this->controller->deleteElectronicAddressAction(new ElectronicAddress());
    }

    /**
     * @test
     */
    public function deleteElectronicAddressActionRemovesAddressOfCurrentUser(): void
    {
        $this->currentUser->expects(self::once())->method('removeElectronicAddress')->with($this->ownElectronicAddress);
        $this->userService->expects(self::once())->method('updateUser')->with($this->currentUser);
        $this->controller->deleteElectronicAddressAction($this->ownElectronicAddress);
    }

    /**
     * @test
     */
    public function editAccountActionDeniesAccountOfAnotherUser(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->controller->editAccountAction(new Account());
    }

    /**
     * @test
     */
    public function updateActionRejectsGetRequests(): void
    {
        $this->useHttpMethod('GET');
        $this->userService->expects(self::never())->method('updateUser');
        $this->assertActionIsRejected(fn () => $this->controller->updateAction($this->currentUser));
    }

    /**
     * @test
     */
    public function updateAccountActionRejectsGetRequests(): void
    {
        $this->useHttpMethod('GET');
        $this->userService->expects(self::never())->method('setUserPassword');
        $this->assertActionIsRejected(fn () => $this->controller->updateAccountAction(['password', 'password']));
    }

    /**
     * @test
     */
    public function createElectronicAddressActionRejectsGetRequests(): void
    {
        $this->useHttpMethod('GET');
        $this->userService->expects(self::never())->method('updateUser');
        $this->assertActionIsRejected(fn () => $this->controller->createElectronicAddressAction(new ElectronicAddress()));
    }

    /**
     * @test
     */
    public function deleteElectronicAddressActionRejectsGetRequests(): void
    {
        $this->useHttpMethod('GET');
        $this->userService->expects(self::never())->method('updateUser');
        $this->assertActionIsRejected(fn () => $this->controller->deleteElectronicAddressAction($this->ownElectronicAddress));
    }

    private function useHttpMethod(string $method): void
    {
        $this->inject($this->controller, 'request', ActionRequest::fromHttpRequest(new ServerRequest($method, 'http://localhost/')));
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
