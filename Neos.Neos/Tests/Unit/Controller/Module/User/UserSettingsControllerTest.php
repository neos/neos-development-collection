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
use Neos\Flow\I18n\Translator;
use Neos\Flow\Security\Account;
use Neos\Flow\Security\Exception\AccessDeniedException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Neos\Controller\Module\User\UserSettingsController;
use Neos\Neos\Domain\Model\User;
use Neos\Neos\Domain\Service\UserService;
use Neos\Party\Domain\Model\ElectronicAddress;
use PHPUnit\Framework\MockObject\MockObject;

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

        $this->inject($this->controller, 'userService', $this->userService);
        $this->inject($this->controller, 'translator', $translator);
        $this->inject($this->controller, 'currentUser', $this->currentUser);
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
}
