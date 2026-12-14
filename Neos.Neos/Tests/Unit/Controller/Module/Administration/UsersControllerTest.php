<?php

declare(strict_types=1);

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

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Neos\Flow\I18n\Translator;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Security\Account;
use Neos\Flow\Security\Authorization\PrivilegeManagerInterface;
use Neos\Flow\Security\Policy\PolicyService;
use Neos\Flow\Security\Policy\Role;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Neos\Controller\Module\Administration\UsersController;
use Neos\Neos\Domain\Model\User;
use Neos\Neos\Domain\Service\UserService;
use Neos\Party\Domain\Model\PersonName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;

class UsersControllerTest extends UnitTestCase
{
    private const USER_MANAGER = 'Neos.Neos:UserManager';
    private const EDITOR = 'Neos.Neos:Editor';
    private const ADMINISTRATOR = 'Neos.Neos:Administrator';

    /** @var UsersController&MockObject */
    private $controller;

    /** @var UserService&MockObject */
    private $userService;

    /** @var PolicyService&MockObject */
    private $policyService;

    /** @var User&MockObject */
    private $currentUser;

    /** @var User&MockObject */
    private $otherUser;

    /** @var Account&MockObject */
    private $account;

    protected function setUp(): void
    {
        $this->controller = $this->getMockBuilder(UsersController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['addFlashMessage', 'redirect', 'forward'])
            ->getMock();

        $this->userService = $this->createMock(UserService::class);
        $this->policyService = $this->createMock(PolicyService::class);
        $this->policyService->method('getRole')->willReturnCallback(static fn (string $identifier) => new Role($identifier));

        $privilegeManager = $this->createMock(PrivilegeManagerInterface::class);
        $privilegeManager->method('isPrivilegeTargetGrantedForRoles')->willReturn(true);

        $translator = $this->createMock(Translator::class);
        $translator->method('translateById')->willReturn('translated');

        $this->currentUser = $this->createUserMock();
        $this->otherUser = $this->createUserMock();
        $this->account = $this->createMock(Account::class);
        $this->account->method('getAccountIdentifier')->willReturn('some-account');
        $this->account->method('getAuthenticationProviderName')->willReturn('Neos.Neos:Backend');

        $this->inject($this->controller, 'userService', $this->userService);
        $this->inject($this->controller, 'policyService', $this->policyService);
        $this->inject($this->controller, 'privilegeManager', $privilegeManager);
        $this->inject($this->controller, 'translator', $translator);
        $this->inject($this->controller, 'currentUser', $this->currentUser);
        $this->inject($this->controller, 'request', ActionRequest::fromHttpRequest(new ServerRequest('POST', 'http://localhost/')));
    }

    public static function forbiddenRoleIdentifiers(): array
    {
        return [
            'fully qualified role' => [[self::USER_MANAGER, self::ADMINISTRATOR]]
        ];
    }

    #[Test]
    #[DataProvider('forbiddenRoleIdentifiers')]
    public function updateAccountRejectsRolesTheCurrentUserDoesNotHold(array $roleIdentifiers): void
    {
        $this->givenNonAdministratorEditing($this->otherUser);

        $this->expectRequestToBeDenied();
        $this->callUpdateAccount($roleIdentifiers, ['new-password', 'new-password']);
    }

    #[Test]
    public function updateAccountRejectsSelfEscalation(): void
    {
        $this->givenNonAdministratorEditing($this->currentUser);

        $this->expectRequestToBeDenied();
        $this->callUpdateAccount([self::USER_MANAGER, self::ADMINISTRATOR], ['new-password', 'new-password']);
    }

    #[Test]
    public function updateAccountAppliesRolesTheCurrentUserHolds(): void
    {
        $this->givenNonAdministratorEditing($this->otherUser);
        $roleIdentifiers = [self::USER_MANAGER];

        $this->userService->expects(self::once())->method('setUserPassword')->with($this->otherUser, 'new-password');
        $this->userService->expects(self::once())->method('setRolesForAccount')->with($this->account, $roleIdentifiers);

        $this->callUpdateAccount($roleIdentifiers, ['new-password', 'new-password']);
    }

    #[Test]
    public function updateAccountAllowsAdministratorsToAssignAnyRole(): void
    {
        $this->userService->method('currentUserIsAdministrator')->willReturn(true);
        $this->userService->method('getUser')->willReturn($this->otherUser);
        $roleIdentifiers = [self::ADMINISTRATOR, self::EDITOR];

        $this->userService->expects(self::once())->method('setRolesForAccount')->with($this->account, $roleIdentifiers);

        $this->callUpdateAccount($roleIdentifiers);
    }

    #[Test]
    public function createRejectsRolesTheCurrentUserDoesNotHold(): void
    {
        $this->givenNonAdministratorEditing($this->otherUser);

        $this->userService->expects(self::never())->method('addUser');
        $this->controller->expects(self::once())->method('redirect')->with('index')
            ->willThrowException(StopActionException::createForResponse(new Response(), ''));

        try {
            $this->controller->createAction('new-user', ['password', 'password'], $this->otherUser, [self::ADMINISTRATOR]);
        } catch (StopActionException) {
            // redirect() stops the action, as it does at runtime
        }
    }

    /**
     * The acting user holds only the UserManager role, and so does the user being edited.
     */
    private function givenNonAdministratorEditing(User $targetUser): void
    {
        $userManagerRole = new Role(self::USER_MANAGER);
        $this->userService->method('currentUserIsAdministrator')->willReturn(false);
        $this->userService->method('getUser')->willReturn($targetUser);
        $this->userService->method('getAllRoles')->willReturn([self::USER_MANAGER => $userManagerRole]);
    }

    private function expectRequestToBeDenied(): void
    {
        $this->userService->expects(self::never())->method('setRolesForAccount');
        $this->userService->expects(self::never())->method('setUserPassword');
        $this->controller->expects(self::once())->method('redirect')->with('index')
            ->willThrowException(StopActionException::createForResponse(new Response(), ''));
    }

    private function callUpdateAccount(array $roleIdentifiers, array $password = []): void
    {
        $this->controller->method('redirect')->willThrowException(StopActionException::createForResponse(new Response(), ''));
        try {
            $this->controller->updateAccountAction($this->account, $roleIdentifiers, $password);
        } catch (StopActionException) {
            // redirect() stops the action, as it does at runtime
        }
    }

    /**
     * @return User&MockObject
     */
    private function createUserMock()
    {
        $name = $this->createMock(PersonName::class);
        $name->method('getFullName')->willReturn('Some User');
        $user = $this->createMock(User::class);
        $user->method('getName')->willReturn($name);
        return $user;
    }
}
