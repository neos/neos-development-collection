<?php

namespace Neos\Neos\Tests\Unit\Controller\Backend;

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
use Neos\Flow\Mvc\View\ViewInterface;
use Neos\Flow\Security\Account;
use Neos\Flow\Security\Exception\AccessDeniedException;
use Neos\Flow\Security\Policy\Role;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Neos\Controller\Backend\ImpersonateController;
use Neos\Neos\Domain\Model\User;
use Neos\Neos\Domain\Service\UserService;
use Neos\Neos\Service\ImpersonateService;
use Neos\Party\Domain\Service\PartyService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Asserts that the {@see ImpersonateController} only impersonates users the current user may
 * also edit in the Users module
 */
class ImpersonateControllerTest extends UnitTestCase
{
    /** @var ImpersonateController&MockObject */
    private $controller;

    /** @var UserService&MockObject */
    private $userService;

    /** @var ImpersonateService&MockObject */
    private $impersonateService;

    /** @var PartyService&MockObject */
    private $partyService;

    /** @var User&MockObject */
    private $currentUser;

    /** @var User&MockObject */
    private $editor;

    /** @var User&MockObject */
    private $administrator;

    /** @var array<string,Role[]> */
    private $rolesByUser = [];

    protected function setUp(): void
    {
        $this->controller = $this->getMockBuilder(ImpersonateController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['redirectIfPossible', 'getImpersonateStatus'])
            ->getMock();
        $this->controller->method('getImpersonateStatus')->willReturn(['status' => true]);

        $this->userService = $this->createMock(UserService::class);
        $this->impersonateService = $this->createMock(ImpersonateService::class);
        $this->partyService = $this->createMock(PartyService::class);

        $everybody = new Role('Neos.Flow:Everybody');
        $editorRole = new Role('Neos.Neos:Editor');
        $userManagerRole = new Role('Neos.Neos:UserManager');
        $administratorRole = new Role('Neos.Neos:Administrator');

        $this->currentUser = $this->createUser([$everybody, $editorRole, $userManagerRole]);
        $this->editor = $this->createUser([$everybody, $editorRole]);
        $this->administrator = $this->createUser([$everybody, $editorRole, $administratorRole]);

        $this->userService->method('getCurrentUser')->willReturn($this->currentUser);
        $this->userService->method('getAllRoles')->willReturnCallback(
            fn (User $user): array => $this->rolesByUser[spl_object_hash($user)]
        );

        $this->inject($this->controller, 'userService', $this->userService);
        $this->inject($this->controller, 'impersonateService', $this->impersonateService);
        $this->inject($this->controller, 'partyService', $this->partyService);
        $this->inject($this->controller, 'view', $this->createMock(ViewInterface::class));
    }

    #[Test]
    public function impersonateActionImpersonatesUserWithRolesOfTheCurrentUser(): void
    {
        $account = $this->accountOf($this->editor);
        $this->impersonateService->expects(self::once())->method('impersonate')->with($account);
        $this->controller->impersonateAction($account);
    }

    #[Test]
    public function impersonateActionDeniesUserWithMoreRoles(): void
    {
        $this->impersonateService->expects(self::never())->method('impersonate');
        $this->expectException(AccessDeniedException::class);
        $this->controller->impersonateAction($this->accountOf($this->administrator));
    }

    #[Test]
    public function impersonateActionDeniesAccountWithoutUser(): void
    {
        $this->impersonateService->expects(self::never())->method('impersonate');
        $this->expectException(AccessDeniedException::class);
        $this->controller->impersonateAction(new Account());
    }

    #[Test]
    public function impersonateActionLetsAdministratorsImpersonateAnybody(): void
    {
        $this->userService->method('currentUserIsAdministrator')->willReturn(true);
        $account = $this->accountOf($this->administrator);
        $this->impersonateService->expects(self::once())->method('impersonate')->with($account);
        $this->controller->impersonateAction($account);
    }

    #[Test]
    public function impersonateUserWithResponseActionImpersonatesUserWithRolesOfTheCurrentUser(): void
    {
        $account = $this->accountOf($this->editor);
        $this->impersonateService->expects(self::once())->method('impersonate')->with($account);
        $this->controller->impersonateUserWithResponseAction($this->editor);
    }

    #[Test]
    public function impersonateUserWithResponseActionDeniesUserWithMoreRoles(): void
    {
        $this->impersonateService->expects(self::never())->method('impersonate');
        $this->expectException(AccessDeniedException::class);
        $this->controller->impersonateUserWithResponseAction($this->administrator);
    }

    #[Test]
    public function impersonateUserWithResponseActionLetsAdministratorsImpersonateAnybody(): void
    {
        $this->userService->method('currentUserIsAdministrator')->willReturn(true);
        $account = $this->accountOf($this->administrator);
        $this->impersonateService->expects(self::once())->method('impersonate')->with($account);
        $this->controller->impersonateUserWithResponseAction($this->administrator);
    }

    /**
     * @param Role[] $roles
     * @return User&MockObject
     */
    private function createUser(array $roles): User
    {
        $user = $this->createMock(User::class);
        $user->method('getAccounts')->willReturn(new ArrayCollection([new Account()]));
        $this->rolesByUser[spl_object_hash($user)] = $roles;
        return $user;
    }

    private function accountOf(User $user): Account
    {
        $account = $user->getAccounts()->first();
        $this->partyService->method('getAssignedPartyOfAccount')->willReturnCallback(
            fn (Account $requestedAccount) => $requestedAccount === $account ? $user : null
        );
        return $account;
    }
}
