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

namespace Neos\Workspace\Ui\Controller;

use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\Dimension\ContentDimensionId;
use Neos\ContentRepository\Core\Feature\WorkspaceCreation\Exception\WorkspaceAlreadyExists;
use Neos\ContentRepository\Core\Feature\WorkspaceRebase\ConflictingEvent;
use Neos\ContentRepository\Core\Feature\WorkspaceRebase\Dto\RebaseErrorHandlingStrategy;
use Neos\ContentRepository\Core\Feature\WorkspaceRebase\Exception\WorkspaceRebaseFailed;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindAncestorNodesFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\Projection\ContentGraph\Nodes;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAddress;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Workspace\ContentStreamId;
use Neos\ContentRepository\Core\SharedModel\Workspace\Workspace;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceStatus;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Diff\Diff;
use Neos\Diff\Renderer\Html\HtmlArrayRenderer;
use Neos\Error\Messages\Message;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\I18n\EelHelper\TranslationHelper;
use Neos\Flow\I18n\Translator;
use Neos\Flow\Log\Utility\LogEnvironment;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Package\PackageManager;
use Neos\Flow\Property\PropertyMapper;
use Neos\Flow\Security\Context;
use Neos\Flow\Security\Policy\PolicyService;
use Neos\Flow\Security\Policy\Role;
use Neos\Fusion\View\FusionView;
use Neos\Media\Domain\Model\AssetInterface;
use Neos\Media\Domain\Model\ImageInterface;
use Neos\Neos\Controller\Module\AbstractModuleController;
use Neos\Neos\Domain\Model\User;
use Neos\Neos\Domain\Model\UserId;
use Neos\Neos\Domain\Model\WorkspaceClassification;
use Neos\Neos\Domain\Model\WorkspaceDescription;
use Neos\Neos\Domain\Model\WorkspaceRole;
use Neos\Neos\Domain\Model\WorkspaceRoleAssignment;
use Neos\Neos\Domain\Model\WorkspaceRoleAssignments;
use Neos\Neos\Domain\Model\WorkspaceRoleSubject;
use Neos\Neos\Domain\Model\WorkspaceRoleSubjects;
use Neos\Neos\Domain\Model\WorkspaceRoleSubjectType;
use Neos\Neos\Domain\Model\WorkspaceTitle;
use Neos\Neos\Domain\NodeLabel\NodeLabelGeneratorInterface;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\Service\UserService;
use Neos\Neos\Domain\Service\WorkspacePublishingService;
use Neos\Neos\Domain\Service\WorkspaceService;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;
use Neos\Neos\FrontendRouting\NodeUriBuilderFactory;
use Neos\Neos\FrontendRouting\SiteDetection\SiteDetectionResult;
use Neos\Neos\PendingChangesProjection\ChangeFinder;
use Neos\Neos\PendingChangesProjection\Changes;
use Neos\Neos\Security\Authorization\ContentRepositoryAuthorizationService;
use Neos\Neos\Utility\NodeTypeWithFallbackProvider;
use Neos\Workspace\Ui\ViewModel\ConfirmDeleteWorkspaceRoleAssignmentFormData;
use Neos\Workspace\Ui\ViewModel\CreateWorkspaceRoleAssignmentFormData;
use Neos\Workspace\Ui\ViewModel\EditWorkspaceRoleAssignmentsFormData;
use Neos\Workspace\Ui\ViewModel\Review\ChangeItem;
use Neos\Workspace\Ui\ViewModel\Review\ContentChangeItem;
use Neos\Workspace\Ui\ViewModel\Review\ContentChangeItems;
use Neos\Workspace\Ui\ViewModel\Review\ContentChangeProperties;
use Neos\Workspace\Ui\ViewModel\Review\ContentChanges\AssetContentChange;
use Neos\Workspace\Ui\ViewModel\Review\ContentChanges\DateTimeContentChange;
use Neos\Workspace\Ui\ViewModel\Review\ContentChanges\ImageContentChange;
use Neos\Workspace\Ui\ViewModel\Review\ContentChanges\TagContentChange;
use Neos\Workspace\Ui\ViewModel\Review\ContentChanges\TextContentChange;
use Neos\Workspace\Ui\ViewModel\Review\DocumentChangeItem;
use Neos\Workspace\Ui\ViewModel\Review\DocumentItem;
use Neos\Workspace\Ui\ViewModel\RoleAssignmentListItem;
use Neos\Workspace\Ui\ViewModel\Workspace\EditWorkspaceFormData;
use Neos\Workspace\Ui\ViewModel\Workspace\PendingChanges;
use Neos\Workspace\Ui\ViewModel\Workspace\Sorting;
use Neos\Workspace\Ui\ViewModel\Workspace\WorkspaceListItem;
use Neos\Workspace\Ui\ViewModel\Workspace\WorkspaceListItems;

/**
 * The Neos Workspace module controller
 *
 * @internal for communication within the Workspace UI only
 */
#[Flow\Scope('singleton')]
class WorkspaceController extends AbstractModuleController
{
    use NodeTypeWithFallbackProvider;

    protected $defaultViewObjectName = FusionView::class;

    #[Flow\Inject]
    protected ContentRepositoryRegistry $contentRepositoryRegistry;

    #[Flow\Inject]
    protected NodeUriBuilderFactory $nodeUriBuilderFactory;

    #[Flow\Inject]
    protected SiteRepository $siteRepository;

    #[Flow\Inject]
    protected PropertyMapper $propertyMapper;

    #[Flow\Inject]
    protected Context $securityContext;

    #[Flow\Inject]
    protected UserService $userService;

    #[Flow\Inject]
    protected PackageManager $packageManager;

    #[Flow\Inject]
    protected WorkspacePublishingService $workspacePublishingService;

    #[Flow\Inject]
    protected WorkspaceService $workspaceService;

    #[Flow\Inject]
    protected NodeLabelGeneratorInterface $nodeLabelGenerator;

    #[Flow\Inject]
    protected Translator $translator;

    #[Flow\Inject]
    protected PolicyService $policyService;

    #[Flow\Inject]
    protected ContentRepositoryAuthorizationService $authorizationService;

    /**
     * Display a list of unpublished content
     */
    public function indexAction(Sorting|null $sorting = null): void
    {
        $sorting ??= new Sorting(
            sortBy: 'title',
            sortAscending: true
        );

        $currentUser = $this->userService->getCurrentUser();
        if ($currentUser === null) {
            throw new \RuntimeException('No user authenticated', 1718308216);
        }

        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);

        $workspaceListItems = $this->getWorkspaceListItems($contentRepository);
        $workspaceListItems = match ($sorting->sortBy) {
            'title' => $workspaceListItems->sortByTitle($sorting->sortAscending),
            default => $workspaceListItems
        };
        $this->view?->assignMultiple([
            'workspaceListItems' => $workspaceListItems,
            'flashMessages' => $this->controllerContext->getFlashMessageContainer()->getMessagesAndFlush(),
            'sorting' => $sorting,
        ]);
    }

    public function reviewAction(WorkspaceName $workspace): void
    {
        $currentUser = $this->userService->getCurrentUser();
        if ($currentUser === null) {
            throw new \RuntimeException('No user authenticated', 1720371024);
        }
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);

        $workspaceObj = $contentRepository->findWorkspaceByName($workspace);
        if (is_null($workspaceObj)) {
            $title = WorkspaceTitle::fromString($workspace->value);
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist', [$title->value]),
                '',
                Message::SEVERITY_ERROR
            );
            $this->forward('index');
        }

        $workspacePermissions = $this->authorizationService->getWorkspacePermissions($contentRepositoryId, $workspace, $this->securityContext->getRoles(), $currentUser->getId());
        if (!$workspacePermissions->read) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.changes.noPermissionToReadWorkspace'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->forward('index');
        }
        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace);
        $baseWorkspaceMetadata = null;
        $baseWorkspacePermissions = null;
        $baseWorkspace = $workspaceObj->baseWorkspaceName !== null
            ? $contentRepository->findWorkspaceByName($workspaceObj->baseWorkspaceName)
            : null;
        if ($baseWorkspace !== null) {
            $baseWorkspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $baseWorkspace->workspaceName);
            $baseWorkspacePermissions = $this->authorizationService->getWorkspacePermissions($contentRepositoryId, $baseWorkspace->workspaceName, $this->securityContext->getRoles(), $currentUser->getId());
        }
        $this->view?->assignMultiple([
            'selectedWorkspaceName' => $workspaceObj->workspaceName->value,
            'selectedWorkspaceLabel' => $workspaceMetadata->title->value,
            'baseWorkspaceName' => $workspaceObj->baseWorkspaceName,
            'baseWorkspaceLabel' => $baseWorkspaceMetadata?->title->value,
            'canPublishToBaseWorkspace' => $baseWorkspacePermissions?->write ?: false,
            'canPublishToWorkspace' => $workspacePermissions->write,
            'siteChanges' => $this->computeSiteChanges($workspaceObj, $contentRepository),
            'contentDimensions' => $contentRepository->getContentDimensionSource()->getContentDimensionsOrderedByPriority(),
            'flashMessages' => $this->controllerContext->getFlashMessageContainer()->getMessagesAndFlush(),
        ]);
    }

    public function newAction(): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);

        $this->view?->assign('baseWorkspaceOptions', $this->prepareBaseWorkspaceOptions($contentRepository, null));
    }

    public function createAction(
        WorkspaceTitle $title,
        WorkspaceName $baseWorkspace,
        WorkspaceDescription $description,
        string $visibility = 'shared',
    ): void {
        $this->requireUnsafeHttpMethod();
        $currentUser = $this->userService->getCurrentUser();
        if ($currentUser === null) {
            throw new \RuntimeException('No user authenticated', 1718303756);
        }

        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $workspaceName = $this->workspaceService->getUniqueWorkspaceName($contentRepositoryId, $title->value);

        $assignments = match ($visibility) {
            'shared' => WorkspaceRoleAssignments::createForSharedWorkspace($currentUser->getId()),
            'private' => WorkspaceRoleAssignments::createForPrivateWorkspace($currentUser->getId()),
            default => throw new \RuntimeException(sprintf('Invalid visibility %s given', $visibility), 1736343542)
        };

        try {
            $this->workspaceService->createSharedWorkspace(
                $contentRepositoryId,
                $workspaceName,
                $title,
                $description,
                $baseWorkspace,
                $assignments
            );
        } catch (WorkspaceAlreadyExists) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceWithThisTitleAlreadyExists'),
                '',
                Message::SEVERITY_WARNING
            );
            $this->throwStatus(400, 'Workspace with this title already exists');
        } catch (\Exception $exception) {
            $this->addFlashMessage(
                $exception->getMessage(),
                $this->getModuleLabel('workspaces.workspaceCouldNotBeCreated'),
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(500, 'Workspace could not be created');
        }
        $this->addFlashMessage($this->getModuleLabel('workspaces.workspaceHasBeenCreated', [$title->value]));
        $this->forward('index');
    }

    /**
     * Edit a workspace
     *
     * @param WorkspaceName $workspaceName The name of the workspace that is being edited
     */
    public function editAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())
            ->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);

        $workspace = $contentRepository->findWorkspaceByName($workspaceName);
        $title = WorkspaceTitle::fromString($workspaceName->value);
        if (is_null($workspace)) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist', [$title->value]),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }

        if ($workspace->isRootWorkspace()) {
            throw new \RuntimeException(sprintf('Workspace %s does not have a base-workspace.', $workspace->workspaceName->value), 1734019485);
        }

        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace->workspaceName);

        $editWorkspaceDto = new EditWorkspaceFormData(
            workspaceName: $workspace->workspaceName,
            workspaceTitle: $workspaceMetadata->title,
            workspaceDescription: $workspaceMetadata->description,
            workspaceHasChanges: $this->computePendingChanges($workspace, $contentRepository)->total > 0,
            baseWorkspaceName: $workspace->baseWorkspaceName,
            baseWorkspaceOptions: $this->prepareBaseWorkspaceOptions($contentRepository, $workspaceName),
        );

        $this->view?->assign('editWorkspaceFormData', $editWorkspaceDto);
    }

    /**
     * Update a workspace
     *
     * @Flow\Validate(argumentName="title", type="\Neos\Flow\Validation\Validator\NotEmptyValidator")
     * @param WorkspaceName $workspaceName The name of the workspace that is being updated
     * @param WorkspaceTitle $title Human friendly title of the workspace, for example "Christmas Campaign"
     * @param WorkspaceDescription $description A description explaining the purpose of the new workspace
     * @param WorkspaceName|null $baseWorkspace The base workspace to rebase this workspace onto if modified
     */
    public function updateAction(
        WorkspaceName $workspaceName,
        WorkspaceTitle $title,
        WorkspaceDescription $description,
        WorkspaceName|null $baseWorkspace = null,
    ): void {
        $this->requireUnsafeHttpMethod();
        $currentUser = $this->userService->getCurrentUser();
        if ($currentUser === null) {
            throw new \RuntimeException('No user is authenticated', 1729505338);
        }

        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);

        if ($title->value === '') {
            $title = WorkspaceTitle::fromString($workspaceName->value);
        }

        $workspace = $contentRepository->findWorkspaceByName($workspaceName);

        $userCanManageWorkspace = $this->authorizationService->getWorkspacePermissions($contentRepositoryId, $workspaceName, $this->securityContext->getRoles(), $this->userService->getCurrentUser()?->getId())->manage;
        if (!$userCanManageWorkspace) {
            $this->throwStatus(403);
        }

        if ($workspace === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }

        // Update Metadata
        $this->workspaceService->setWorkspaceTitle(
            $contentRepositoryId,
            $workspaceName,
            $title,
        );
        $this->workspaceService->setWorkspaceDescription(
            $contentRepositoryId,
            $workspaceName,
            $description,
        );

        if ($baseWorkspace !== null && $workspace->baseWorkspaceName?->equals($baseWorkspace) === false) {
            // Update Base Workspace
            $this->workspacePublishingService->changeBaseWorkspace(
                $contentRepositoryId,
                $workspaceName,
                $baseWorkspace
            );
        }

        $this->addFlashMessage(
            $this->getModuleLabel(
                'workspaces.workspaceHasBeenUpdated',
                [$title->value],
            )
        );

        $this->forward('index');
    }

    /**
     * Delete a workspace
     *
     * @throws StopActionException
     */
    public function deleteAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);

        $workspace = $contentRepository->findWorkspaceByName($workspaceName);
        if ($workspace === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }

        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace->workspaceName);

        if ($workspaceMetadata->classification === WorkspaceClassification::PERSONAL) {
            $this->throwStatus(403, 'Personal workspaces cannot be deleted');
        }

        $dependentWorkspaces = $contentRepository->findWorkspaces()->getDependantWorkspaces($workspaceName);
        if (!$dependentWorkspaces->isEmpty()) {
            $dependentWorkspaceTitles = [];
            /** @var Workspace $dependentWorkspace */
            foreach ($dependentWorkspaces as $dependentWorkspace) {
                $dependentWorkspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $dependentWorkspace->workspaceName);
                $dependentWorkspaceTitles[] = $dependentWorkspaceMetadata->title->value;
            }

            $message = $this->getModuleLabel(
                'workspaces.workspaceCannotBeDeletedBecauseOfDependencies',
                [$workspaceMetadata->title->value, implode(', ', $dependentWorkspaceTitles)],
            );
            $this->addFlashMessage($message, '', Message::SEVERITY_WARNING);
            $this->throwStatus(403, 'Workspace has dependencies');
        }

        $nodesCount = 0;

        try {
            $nodesCount = $contentRepository->projectionState(ChangeFinder::class)
                ->countByContentStreamId(
                    $workspace->currentContentStreamId
                );
        } catch (\Exception $exception) {
            $message = $this->getModuleLabel(
                'workspaces.notDeletedErrorWhileFetchingUnpublishedNodes',
                [$workspaceMetadata->title->value],
            );
            $this->addFlashMessage($message, '', Message::SEVERITY_WARNING);
            $this->throwStatus(500, 'Error while fetching unpublished nodes');
        }
        if ($nodesCount > 0) {
            $message = $this->getModuleLabel(
                'workspaces.workspaceCannotBeDeletedBecauseOfUnpublishedNodes',
                [$workspaceMetadata->title->value, $nodesCount],
                $nodesCount,
            );
            $this->addFlashMessage($message, '', Message::SEVERITY_WARNING);
            $this->throwStatus(403, 'Workspace has unpublished nodes');
            // delete workspace on POST -> TODO: Split this into 2 actions like the create or edit workflows
        } elseif ($this->request->getHttpRequest()->getMethod() === 'POST') {
            $this->workspaceService->deleteWorkspace($contentRepositoryId, $workspaceName);

            $this->addFlashMessage(
                $this->getModuleLabel(
                    'workspaces.workspaceHasBeenRemoved',
                    [$workspaceMetadata->title->value],
                )
            );
            // Render a confirmation form if the request is not a POST request
        } else {
            $this->view?->assign('workspaceName', $workspace->workspaceName->value);
            $this->view?->assign('workspaceTitle', $workspaceMetadata->title->value);
        }
    }

    public function editWorkspaceRoleAssignmentsAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspaceName);

        // Show warning if user is not allowed to manage the role assignments in the workspace
        $currentUser = $this->userService->getCurrentUser();

        $permissions = $this->authorizationService->getWorkspacePermissions(
            $contentRepositoryId,
            $workspaceName,
            $this->securityContext->getRoles(),
            $currentUser?->getId()
        );

        $roleAssignmentsEditable = $permissions->manage;

        if (!$roleAssignmentsEditable) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.noPermissionToManageRoleAssignments', ['workspace' => $workspaceMetadata->title->value]),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(403);
        }

        /** @var array<RoleAssignmentListItem> $workspaceUserRoleAssignments */
        $workspaceUserRoleAssignments = [];
        /** @var array<RoleAssignmentListItem> $workspaceGroupRoleAssignments */
        $workspaceGroupRoleAssignments = [];

        foreach ($this->workspaceService->getWorkspaceRoleAssignments($contentRepositoryId, $workspaceName) as $workspaceRoleAssignment) {
            $subjectLabel = match ($workspaceRoleAssignment->subject->type) {
                WorkspaceRoleSubjectType::USER => $this->userService->findUserById(UserId::fromString($workspaceRoleAssignment->subject->value))?->getLabel() ?? $workspaceRoleAssignment->subject->value,
                WorkspaceRoleSubjectType::GROUP => $this->policyService->getRole($workspaceRoleAssignment->subject->value)->getLabel() ?: $workspaceRoleAssignment->subject->value,
            };

            $roleLabel = $workspaceRoleAssignment->role->value;
            switch ($workspaceRoleAssignment->subject->type) {
                case WorkspaceRoleSubjectType::USER:
                    $workspaceUserRoleAssignments[] = new RoleAssignmentListItem(
                        subjectValue: $workspaceRoleAssignment->subject->value,
                        subjectLabel: $subjectLabel,
                        roleLabel: $roleLabel,
                        subjectType: $workspaceRoleAssignment->subject->type->value,
                        deletable: $workspaceRoleAssignment->subject->value !== $currentUser?->getId()->value,
                    );
                    break;
                case WorkspaceRoleSubjectType::GROUP:
                    $workspaceGroupRoleAssignments[] = new RoleAssignmentListItem(
                        subjectValue: $workspaceRoleAssignment->subject->value,
                        subjectLabel: $subjectLabel,
                        roleLabel: $roleLabel,
                        subjectType: $workspaceRoleAssignment->subject->type->value,
                        deletable: true,
                    );
                    break;
            }
        }

        $editWorkspaceRoleAssignmentsFormData = new EditWorkspaceRoleAssignmentsFormData(
            workspaceName: $workspaceName,
            workspaceTitle: $workspaceMetadata->title,
            roleAssignmentsEditable: $roleAssignmentsEditable,
            userRoleAssignments: $workspaceUserRoleAssignments,
            groupRoleAssignments: $workspaceGroupRoleAssignments,
        );

        $this->view?->assign('editWorkspaceRoleAssignmentsFormData', $editWorkspaceRoleAssignmentsFormData);
    }

    public function createUserWorkspaceRoleAssignmentAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspaceName);
        $workspaceRoleAssignments = $this->workspaceService->getWorkspaceRoleAssignments($contentRepositoryId, $workspaceName);
        $users = $this->userService->getUsers()->toArray();
        $usersById = array_reduce($users, static function (array $carry, User $user) {
            $carry[$user->getId()->value] = $user->getLabel();
            return $carry;
        }, []);

        $existingSubjects = $workspaceRoleAssignments->getSubjects();
        $possibleSubjects = WorkspaceRoleSubjects::fromArray(
            array_map(
                static fn (User $user) => WorkspaceRoleSubject::createForUser($user->getId()),
                $users
            )
        )->difference($existingSubjects);

        $userOptions = [];
        foreach ($possibleSubjects as $subject) {
            $userOptions[$subject->value] = $usersById[$subject->value];
        }
        asort($userOptions, SORT_NATURAL | SORT_FLAG_CASE);

        $workspaceRoles = WorkspaceRole::cases();
        /** @var array<string, string> $roleOptions where key is the Id and value is the translated label of the Role */
        $roleOptions = [];
        foreach ($workspaceRoles as $workspaceRole) {
            $roleOptions[$workspaceRole->value] = $this->getModuleLabel("workspaces.workspace.workspaceRoleAssignment.role.label.$workspaceRole->value");
        }
        asort($roleOptions, SORT_NATURAL | SORT_FLAG_CASE);

        $this->view?->assign('createWorkspaceRoleAssignmentFormData', new CreateWorkspaceRoleAssignmentFormData(
            workspaceName: $workspaceName,
            workspaceTitle: $workspaceMetadata->title,
            options: $userOptions,
            roleOptions: $roleOptions,
        ));
    }
    public function createGroupWorkspaceRoleAssignmentAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspaceName);
        $workspaceRoleAssignments = $this->workspaceService->getWorkspaceRoleAssignments(
            $contentRepositoryId,
            $workspaceName
        );
        $rolesInSystem = $this->policyService->getRoles();
        $rolesByIdentifier = array_reduce($rolesInSystem, static function (array $carry, Role $role) {
            $carry[$role->getIdentifier()] = $role->getLabel();
            return $carry;
        }, []);

        $existingSubjects = $workspaceRoleAssignments->getSubjects();
        $possibleSubjects = WorkspaceRoleSubjects::fromArray(
            array_map(
                static fn (Role $role) => WorkspaceRoleSubject::createForGroup($role->getIdentifier()),
                $rolesInSystem
            )
        )->difference($existingSubjects);

        $groupOptions = [];
        foreach ($possibleSubjects as $subject) {
            $groupOptions[$subject->value] = $rolesByIdentifier[$subject->value];
        }
        asort($groupOptions, SORT_NATURAL | SORT_FLAG_CASE);

        $workspaceRoles = WorkspaceRole::cases();
        /** @var array<string, string> $roleOptions where key is the id and value is the translated label of the Role */
        $roleOptions = [];
        foreach ($workspaceRoles as $workspaceRole) {
            $roleOptions[$workspaceRole->value] = $this->getModuleLabel("workspaces.workspace.workspaceRoleAssignment.role.label.$workspaceRole->value");
        }
        asort($roleOptions, SORT_NATURAL | SORT_FLAG_CASE);

        $this->view?->assign('createWorkspaceRoleAssignmentFormData', new CreateWorkspaceRoleAssignmentFormData(
            workspaceName: $workspaceName,
            workspaceTitle: $workspaceMetadata->title,
            options: $groupOptions,
            roleOptions: $roleOptions,
        ));
    }

    public function addWorkspaceRoleAssignmentAction(
        WorkspaceName $workspaceName,
        string $subject,
        string $subjectType,
        string $role,
    ): void {
        $this->requireUnsafeHttpMethod();
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $userCanManageWorkspace = $this->authorizationService->getWorkspacePermissions(
            $contentRepositoryId,
            $workspaceName,
            $this->securityContext->getRoles(),
            $this->userService->getCurrentUser()?->getId()
        )->manage;
        if (!$userCanManageWorkspace) {
            $this->throwStatus(403);
        }

        $workspaceRoleSubjectType = WorkspaceRoleSubjectType::from($subjectType);
        try {
            $workspaceRoleSubject = WorkspaceRoleSubject::create($workspaceRoleSubjectType, $subject);
        } catch (\InvalidArgumentException $e) {
            $this->logger->error(
                sprintf('Error when adding workspace role assignment: %s', $e->getMessage()),
                LogEnvironment::fromMethodName(__METHOD__)
            );
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.roleAssignmentCouldNotBeAdded'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(400, 'Invalid role');
        }

        $workspaceRole = WorkspaceRole::from($role);
        $roleAdded = false;
        if ($workspaceRoleSubjectType === WorkspaceRoleSubjectType::USER) {
            $user = $this->userService->findUserById(UserId::fromString($workspaceRoleSubject->value));
            if ($user !== null) {
                $workspaceRoleAssignment = WorkspaceRoleAssignment::createForUser(
                    UserId::fromString($workspaceRoleSubject->value),
                    $workspaceRole
                );
                $roleAdded = $this->addWorkspaceRoleAssignment($workspaceName, $workspaceRoleAssignment);
            }
            /** @phpstan-ignore identical.alwaysTrue (for readability) */
        } elseif ($workspaceRoleSubjectType === WorkspaceRoleSubjectType::GROUP) {
            $workspaceRoleAssignment = WorkspaceRoleAssignment::createForGroup(
                $workspaceRoleSubject->value,
                $workspaceRole
            );
            $roleAdded = $this->addWorkspaceRoleAssignment($workspaceName, $workspaceRoleAssignment);
        } else {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.roleAssignmentCouldNotBeAdded'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(400, 'Invalid subject type');
        }

        if (!$roleAdded) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.roleAssignmentCouldNotBeAdded'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(400, 'Could not add role');
        }
        $this->forward('editWorkspaceRoleAssignments', null, null, ['workspaceName' => $workspaceName->value]);
    }

    public function confirmDeleteWorkspaceRoleAssignmentAction(
        WorkspaceName $workspaceName,
        string $subjectValue,
        string $subjectType,
        string $subjectLabel,
        string $roleLabel,
    ): void {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspaceName);

        $confirmDeleteWorkspaceRoleAssignmentFormData = new ConfirmDeleteWorkspaceRoleAssignmentFormData(
            workspaceName: $workspaceName,
            workspaceTitle: $workspaceMetadata->title,
            subjectValue: $subjectValue,
            subjectType: $subjectType,
            subjectLabel: $subjectLabel,
            roleLabel: $roleLabel,
        );

        $this->view?->assign('confirmDeleteWorkspaceRoleAssignmentFormData', $confirmDeleteWorkspaceRoleAssignmentFormData);
    }

    public function deleteWorkspaceRoleAssignmentAction(WorkspaceName $workspaceName, string $subjectValue, string $subjectType): void
    {
        $this->requireUnsafeHttpMethod();
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $userCanManageWorkspace = $this->authorizationService->getWorkspacePermissions(
            $contentRepositoryId,
            $workspaceName,
            $this->securityContext->getRoles(),
            $this->userService->getCurrentUser()?->getId()
        )->manage;
        if (!$userCanManageWorkspace) {
            $this->throwStatus(403);
        }
        try {
            $this->workspaceService->unassignWorkspaceRole(
                $contentRepositoryId,
                $workspaceName,
                WorkspaceRoleSubject::create(
                    WorkspaceRoleSubjectType::from($subjectType),
                    $subjectValue
                )
            );
        } catch (\Exception $e) {
            $this->logger->error(
                sprintf('Error when deleting workspace role assignment: %s', $e->getMessage()),
                LogEnvironment::fromMethodName(__METHOD__)
            );
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.roleAssignmentCouldNotBeDeleted'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(500, 'Role assignment could not be deleted');
        }

        $this->redirect('editWorkspaceRoleAssignments', null, null, ['workspaceName' => $workspaceName->value]);
    }

    /**
     * Publish a single document node
     */
    public function publishDocumentAction(string $nodeAddress, WorkspaceName $selectedWorkspace): void
    {
        $this->requireUnsafeHttpMethod();
        $nodeAddressInstance = NodeAddress::fromJsonString($nodeAddress);
        $contentRepositoryId = $nodeAddressInstance->contentRepositoryId;
        $this->workspacePublishingService->publishChangesInDocument(
            $contentRepositoryId,
            $selectedWorkspace,
            $nodeAddressInstance->aggregateId
        );

        $this->addFlashMessage($this->getModuleLabel('workspaces.selectedChangeHasBeenPublished'));
        $this->forward('review', null, null, ['workspace' => $selectedWorkspace->value]);
    }

    /**
     * Discard a single document node
     *
     * @throws WorkspaceRebaseFailed
     */
    public function discardDocumentAction(string $nodeAddress, WorkspaceName $selectedWorkspace): void
    {
        $this->requireUnsafeHttpMethod();
        $nodeAddressInstance = NodeAddress::fromJsonString($nodeAddress);
        $contentRepositoryId = $nodeAddressInstance->contentRepositoryId;
        $this->workspacePublishingService->discardChangesInDocument(
            $contentRepositoryId,
            $selectedWorkspace,
            $nodeAddressInstance->aggregateId
        );

        $this->addFlashMessage($this->getModuleLabel('workspaces.selectedChangeHasBeenDiscarded'));
        $this->forward('review', null, null, ['workspace' => $selectedWorkspace->value]);
    }

    /**
     * @psalm-param list<string> $nodes
     */
    public function publishOrDiscardNodesAction(array $nodes, string $action, WorkspaceName $workspace): void
    {
        $this->requireUnsafeHttpMethod();
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())
            ->contentRepositoryId;

        switch ($action) {
            case 'publish':
                foreach ($nodes as $node) {
                    $nodeAddress = NodeAddress::fromJsonString($node);
                    $this->workspacePublishingService->publishChangesInDocument(
                        $contentRepositoryId,
                        $workspace,
                        $nodeAddress->aggregateId
                    );
                }
                $this->addFlashMessage(
                    $this->getModuleLabel('workspaces.selectedChangesHaveBeenPublished')
                );
                break;
            case 'discard':
                foreach ($nodes as $node) {
                    $nodeAddress = NodeAddress::fromJsonString($node);
                    $this->workspacePublishingService->discardChangesInDocument(
                        $contentRepositoryId,
                        $workspace,
                        $nodeAddress->aggregateId
                    );
                }
                $this->addFlashMessage($this->getModuleLabel('workspaces.selectedChangesHaveBeenDiscarded'));
                break;
            default:
                throw new \RuntimeException('Invalid action "' . htmlspecialchars($action) . '" given.', 1346167441);
        }
        $this->forward('review', null, null, ['workspace' => $workspace->value]);
    }

    /**
     * Publishes the whole workspace
     */
    public function publishWorkspaceAction(WorkspaceName $workspace): void
    {
        $this->requireUnsafeHttpMethod();
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $publishingResult = $this->workspacePublishingService->publishWorkspace(
            $contentRepositoryId,
            $workspace,
        );
        $this->addFlashMessage(
            $this->getModuleLabel(
                'workspaces.allChangesInWorkspaceHaveBeenPublished',
                [
                    htmlspecialchars($workspace->value),
                    htmlspecialchars($publishingResult->targetWorkspaceName->value)
                ],
            )
        );
        $this->forward('index');
    }

    public function confirmPublishAllChangesAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);
        $workspace = $contentRepository->findWorkspaceByName($workspaceName);
        if ($workspace === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }

        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace->workspaceName);
        $this->view?->assignMultiple([
            'workspaceName' => $workspaceName->value,
            'workspaceTitle' => $workspaceMetadata->title->value,
        ]);
    }

    public function confirmDiscardAllChangesAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);
        $workspace = $contentRepository->findWorkspaceByName($workspaceName);
        if ($workspace === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }

        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace->workspaceName);
        $this->view?->assignMultiple([
            'workspaceName' => $workspaceName->value,
            'workspaceTitle' => $workspaceMetadata->title->value,
        ]);
    }

    public function confirmPublishSelectedChangesAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);
        $workspace = $contentRepository->findWorkspaceByName($workspaceName);
        if ($workspace === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }
        $baseWorkspace = $this->requireBaseWorkspace($workspace, $contentRepository);

        $baseWorkspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $baseWorkspace->workspaceName);
        $this->view?->assignMultiple([
            'workspaceName' => $workspaceName->value,
            'baseWorkspaceTitle' => $baseWorkspaceMetadata->title->value,
        ]);
    }

    public function confirmDiscardSelectedChangesAction(WorkspaceName $workspaceName): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);
        $workspace = $contentRepository->findWorkspaceByName($workspaceName);
        if ($workspace === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }

        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace->workspaceName);
        $this->view?->assignMultiple([
            'workspaceName' => $workspaceName->value,
            'workspaceTitle' => $workspaceMetadata->title->value,
        ]);
    }

    /**
     * Discards content of the whole workspace
     *
     * @param WorkspaceName $workspace
     */
    public function discardWorkspaceAction(WorkspaceName $workspace): void
    {
        $this->requireUnsafeHttpMethod();
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;

        $this->workspacePublishingService->discardAllWorkspaceChanges(
            $contentRepositoryId,
            $workspace,
        );
        $this->addFlashMessage(
            $this->getModuleLabel(
                'workspaces.allChangesInWorkspaceHaveBeenDiscarded',
                [htmlspecialchars($workspace->value)],
            )
        );
        $this->forward('review', null, null, ['workspace' => $workspace->value]);
    }

    /**
     * Rebase a workspace
     */
    public function rebaseAction(WorkspaceName $workspaceName, bool $force): void
    {
        $this->requireUnsafeHttpMethod();
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;

        try {
            $this->workspacePublishingService->rebaseWorkspace(
                $contentRepositoryId,
                $workspaceName,
                $force ? RebaseErrorHandlingStrategy::STRATEGY_FORCE : RebaseErrorHandlingStrategy::STRATEGY_FAIL
            );
            $this->addFlashMessage($this->getModuleLabel('workspaces.workspaceHasBeenRebased'));
            $this->forward('index');
        } catch (WorkspaceRebaseFailed $e) {
            if ($force) {
                $this->addFlashMessage($this->getModuleLabel('workspaces.ForceRebaseWorkspaceFailed'));
                $this->forward('index');
            }
            $conflictInformation = array_map(fn (ConflictingEvent $conflictingEvent) => [
                'error' => $conflictingEvent->getException()->getMessage(),
                'affectedNode' => $conflictingEvent->getAffectedNodeAggregateId(),
                'event' => (new \ReflectionClass($conflictingEvent->getEvent()))->getShortName() . ' ' . $conflictingEvent->getSequenceNumber()->value,
                'eventPayload' => htmlentities(json_encode($conflictingEvent->getEvent(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), ENT_NOQUOTES),
            ], iterator_to_array($e->conflictingEvents));
        }
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);
        $workspace = $contentRepository->findWorkspaceByName($workspaceName);
        if ($workspace === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }
        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace->workspaceName);
        if ($workspace->baseWorkspaceName === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }
        $baseWorkspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace->baseWorkspaceName);
        $this->response->addHttpHeader('HX-Retarget', '#popover-container');
        $this->response->addHttpHeader('HX-ReSwap', 'innerHTML');

        $this->view?->assignMultiple([
            'workspaceName' => $workspaceName->value,
            'workspaceTitle' => $workspaceMetadata->title->value,
            'baseWorkspaceTitle' => $baseWorkspaceMetadata->title->value,
            'conflictInformation' => $conflictInformation,
        ]);
    }

    /**
     * Confirm force rebase a workspace
     */
    public function rebaseConfirmAction(WorkspaceName $workspaceName, int $conflictCount): void
    {
        $contentRepositoryId = SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId;

        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);
        $workspace = $contentRepository->findWorkspaceByName($workspaceName);
        if ($workspace === null) {
            $this->addFlashMessage(
                $this->getModuleLabel('workspaces.workspaceDoesNotExist'),
                '',
                Message::SEVERITY_ERROR
            );
            $this->throwStatus(404, 'Workspace does not exist');
        }
        $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $workspace->workspaceName);

        $this->view?->assignMultiple([
            'workspaceName' => $workspaceName->value,
            'workspaceTitle' => $workspaceMetadata->title->value,
            'conflictCount' => $conflictCount
        ]);
    }

    /**
     * Computes the number of added, changed and removed nodes for the given workspace
     */
    protected function computePendingChanges(Workspace $selectedWorkspace, ContentRepository $contentRepository): PendingChanges
    {
        $changesCount = ['new' => 0, 'changed' => 0, 'removed' => 0];
        foreach ($this->getChangesFromWorkspace($selectedWorkspace, $contentRepository) as $change) {
            if ($change->deleted) {
                $changesCount['removed']++;
            } elseif ($change->created) {
                $changesCount['new']++;
            } else {
                $changesCount['changed']++;
            }
        }
        return new PendingChanges(new: $changesCount['new'], changed: $changesCount['changed'], removed:$changesCount['removed']);
    }

    /**
     * Builds an array of changes for sites in the given workspace
     * @return array<string,mixed>
     */
    protected function computeSiteChanges(Workspace $selectedWorkspace, ContentRepository $contentRepository): array
    {
        $siteChanges = [];
        $changes = $this->getChangesFromWorkspace($selectedWorkspace, $contentRepository);
        $contentGraph = $contentRepository->getContentGraph($selectedWorkspace->workspaceName);
        foreach ($changes as $change) {
            if ($change->originDimensionSpacePoint) {
                $subgraph = $contentGraph->getSubgraph(
                    $change->originDimensionSpacePoint->toDimensionSpacePoint(),
                    VisibilityConstraints::createEmpty()
                );
                $node = $subgraph->findNodeById($change->nodeAggregateId);
            } else {
                // for changes like NodeAggregateNameWasChanged or NodeAggregateTypeWasChanged, get a random occupying node:
                $nodeAggregate = $contentGraph->findNodeAggregateById($change->nodeAggregateId);
                if ($nodeAggregate === null) {
                    continue;
                }
                $occupiedDimensionSpacePoints = $nodeAggregate->occupiedDimensionSpacePoints->getPoints();
                assert($occupiedDimensionSpacePoints !== []);
                $arbitraryDimensionSpacePoint = reset($occupiedDimensionSpacePoints);
                $node = $nodeAggregate->getNodeByOccupiedDimensionSpacePoint($arbitraryDimensionSpacePoint);
                $subgraph = $contentGraph->getSubgraph(
                    $arbitraryDimensionSpacePoint->toDimensionSpacePoint(),
                    VisibilityConstraints::createEmpty()
                );
            }
            if ($node) {
                $documentNode = null;
                $siteNode = null;
                $ancestors = $subgraph->findAncestorNodes(
                    $node->aggregateId,
                    FindAncestorNodesFilter::create()
                );
                $ancestors = Nodes::fromArray([$node])->merge($ancestors);

                $nodePathSegments = [];
                $documentPathSegments = [];
                $documentPathSegmentsNames = [];
                foreach ($ancestors as $ancestor) {
                    $pathSegment = $ancestor->name ?: NodeName::fromString($ancestor->aggregateId->value);
                    // Don't include `sites` path as they are not needed
                    // by the HTML/JS magic and won't be included as `$documentPathSegments`
                    if (!$this->getNodeType($ancestor)->isOfType(NodeTypeNameFactory::NAME_SITES)) {
                        $nodePathSegments[] = $pathSegment;
                    }
                    if ($this->getNodeType($ancestor)->isOfType(NodeTypeNameFactory::NAME_DOCUMENT)) {
                        $documentPathSegments[] = $pathSegment;
                        $documentPathSegmentsNames[] = $this->nodeLabelGenerator->getLabel($ancestor);
                        if (is_null($documentNode)) {
                            $documentNode = $ancestor;
                        }
                    }
                    if ($this->getNodeType($ancestor)->isOfType(NodeTypeNameFactory::NAME_SITE)) {
                        $siteNode = $ancestor;
                    }
                }

                // Neither $documentNode, $siteNode or its cannot really be null, this is just for type checks;
                // We should probably throw an exception though

                if ($documentNode !== null && $siteNode !== null && $siteNode->name) {
                    $siteNodeName = $siteNode->name->value;
                    // Reverse `$documentPathSegments` to start with the site node.
                    // The paths are used for grouping the nodes and for selecting a tree of nodes.
                    $documentPath = implode(
                        '/',
                        array_reverse(
                            array_map(
                                fn (NodeName $nodeName): string => $nodeName->value,
                                $documentPathSegments
                            )
                        )
                    );
                    // Reverse `$nodePathSegments` to start with the site node.
                    // The paths are used for grouping the nodes and for selecting a tree of nodes.
                    $relativePath = implode(
                        '/',
                        array_reverse(
                            array_map(
                                fn (NodeName $nodeName): string => $nodeName->value,
                                $nodePathSegments
                            )
                        )
                    );

                    if (!isset($siteChanges[$siteNodeName]['documents'][$documentPath]['document'])) {
                        $documentNodeAddress = NodeAddress::create(
                            $contentRepository->id,
                            $selectedWorkspace->workspaceName,
                            $documentNode->originDimensionSpacePoint->toDimensionSpacePoint(),
                            $documentNode->aggregateId
                        );
                        $documentType = $contentRepository->getNodeTypeManager()->getNodeType($documentNode->nodeTypeName);
                        $siteChanges[$siteNodeName]['documents'][$documentPath]['document'] = new DocumentItem(
                            documentBreadCrumb: array_reverse($documentPathSegmentsNames),
                            aggregateId: $documentNodeAddress->aggregateId->value,
                            documentNodeAddress: $documentNodeAddress->toJson(),
                            documentIcon: $documentType?->getFullConfiguration()['ui']['icon'] ?? null
                        );
                    }

                    if ($documentNode->equals($node)) {
                        $siteChanges[$siteNodeName]['documents'][$documentPath]['documentChanges'] = new DocumentChangeItem(
                            isRemoved: $change->deleted,
                            isNew: $change->created,
                            isMoved: $change->moved,
                            isHidden: $documentNode->tags->contain(NeosSubtreeTag::disabled()),
                        );
                    }

                    $nodeAddress = NodeAddress::fromNode($node);
                    $nodeType = $contentRepository->getNodeTypeManager()->getNodeType($node->nodeTypeName);
                    $dimensions = [];
                    foreach ($node->dimensionSpacePoint->coordinates as $id => $coordinate) {
                        $contentDimension = new ContentDimensionId($id);
                        $dimensions[] = $contentRepository->getContentDimensionSource()
                            ->getDimension($contentDimension)
                            ?->getValue($coordinate)
                            ?->configuration['label'] ?? $coordinate;
                    }
                    $siteChanges[$siteNodeName]['documents'][$documentPath]['changes'][$node->dimensionSpacePoint->hash][$relativePath] = new ChangeItem(
                        serializedNodeAddress: $nodeAddress->toJson(),
                        hidden: $node->tags->contain(NeosSubtreeTag::disabled()),
                        isRemoved: $change->deleted,
                        isNew: $change->created,
                        isMoved: $change->moved,
                        dimensions: $dimensions,
                        lastModificationDateTime: $node->timestamps->lastModified?->format('Y-m-d H:i'),
                        createdDateTime: $node->timestamps->created->format('Y-m-d H:i'),
                        label: $this->nodeLabelGenerator->getLabel($node),
                        icon: $nodeType?->getFullConfiguration()['ui']['icon'],
                        contentChanges: $this->renderContentChanges(
                            $node,
                            $change->contentStreamId,
                            $contentRepository
                        )
                    );
                }
            }
        }

        ksort($siteChanges);
        foreach ($siteChanges as $siteKey => $site) {
            foreach ($site['documents'] as $documentKey => $document) {
                ksort($siteChanges[$siteKey]['documents'][$documentKey]['changes']);
            }
            ksort($siteChanges[$siteKey]['documents']);
        }
        return $siteChanges;
    }

    /**
     * Retrieves the given node's corresponding node in the base content stream
     * (that is, which would be overwritten if the given node would be published)
     */
    protected function getOriginalNode(
        Node $modifiedNode,
        WorkspaceName $baseWorkspaceName,
        ContentRepository $contentRepository,
    ): ?Node {
        $baseSubgraph = $contentRepository->getContentGraph($baseWorkspaceName)->getSubgraph(
            $modifiedNode->dimensionSpacePoint,
            VisibilityConstraints::createEmpty()
        );
        return $baseSubgraph->findNodeById($modifiedNode->aggregateId);
    }

    /**
     * Renders the difference between the original and the changed content of the given node and returns it, along
     * with meta information
     */
    protected function renderContentChanges(
        Node $changedNode,
        ContentStreamId $contentStreamIdOfOriginalNode,
        ContentRepository $contentRepository,
    ): ContentChangeItems {
        $currentWorkspace = $contentRepository->findWorkspaces()->find(
            fn (Workspace $potentialWorkspace) => $potentialWorkspace->currentContentStreamId->equals($contentStreamIdOfOriginalNode)
        );
        $originalNode = null;
        if ($currentWorkspace !== null) {
            $baseWorkspace = $this->requireBaseWorkspace($currentWorkspace, $contentRepository);
            $originalNode = $this->getOriginalNode($changedNode, $baseWorkspace->workspaceName, $contentRepository);
        }

        $contentChanges = [];

        $changeNodePropertiesDefaults = $this->getNodeType($changedNode)->getDefaultValuesForProperties();

        $renderer = new HtmlArrayRenderer();

        $actualOriginalTags = $originalNode?->tags->withoutInherited()->all();
        $actualChangedTags = $changedNode->tags->withoutInherited()->all();

        if ($actualOriginalTags?->equals($actualChangedTags) === false) {
            $contentChanges['tags'] = new ContentChangeItem(
                properties: new ContentChangeProperties(
                    type: 'tags',
                    propertyLabel: $this->getModuleLabel('workspaces.changedTags'),
                ),
                changes: new TagContentChange(
                    addedTags: $actualChangedTags->difference($actualOriginalTags)->toStringArray(),
                    removedTags: $actualOriginalTags->difference($actualChangedTags)->toStringArray(),
                )
            );
        }
        $changedProperties = iterator_to_array($changedNode->properties);
        $originalProperties = $originalNode !== null ? iterator_to_array($originalNode->properties) : [];
        foreach (array_keys($changedProperties + $originalProperties) as $propertyName) {
            $changedPropertyValue = $changedProperties[$propertyName] ?? null;
            $originalPropertyValue = $originalProperties[$propertyName] ?? null;
            if (
                ($originalNode === null && empty($changedPropertyValue))
                || (
                    isset($changeNodePropertiesDefaults[$propertyName])
                    && $changedPropertyValue === $changeNodePropertiesDefaults[$propertyName]
                )
            ) {
                continue;
            }

            if ($changedPropertyValue === $originalPropertyValue) {
                continue;
            }

            if (!is_object($originalPropertyValue) && !is_object($changedPropertyValue)) {
                $originalSlimmedDownContent = $this->renderSlimmedDownContent($originalPropertyValue);
                $changedSlimmedDownContent = $this->renderSlimmedDownContent($changedPropertyValue);

                $diff = new Diff(
                    explode("\n", $originalSlimmedDownContent),
                    explode("\n", $changedSlimmedDownContent),
                    ['context' => 1]
                );
                $diffArray = $diff->render($renderer);
                $this->postProcessDiffArray($diffArray);

                if (count($diffArray) > 0) {
                    $contentChanges[$propertyName] = new ContentChangeItem(
                        properties: new ContentChangeProperties(
                            type: 'text',
                            propertyLabel: $this->getPropertyLabel($propertyName, $changedNode)
                        ),
                        changes: new TextContentChange(
                            diff: $diffArray
                        )
                    );
                }
                // The && in belows condition is on purpose as creating a thumbnail for comparison only works
                // if actually BOTH are ImageInterface (or NULL).
            } elseif (
                ($originalPropertyValue instanceof ImageInterface || $originalPropertyValue === null)
                && ($changedPropertyValue instanceof ImageInterface || $changedPropertyValue === null)
            ) {
                $contentChanges[$propertyName] = new ContentChangeItem(
                    properties: new ContentChangeProperties(
                        type: 'image',
                        propertyLabel: $this->getPropertyLabel($propertyName, $changedNode)
                    ),
                    changes: new ImageContentChange(
                        original: $originalPropertyValue,
                        changed: $changedPropertyValue
                    )
                );
            } elseif (
                $originalPropertyValue instanceof AssetInterface
                || $changedPropertyValue instanceof AssetInterface
            ) {
                $contentChanges[$propertyName] = new ContentChangeItem(
                    properties: new ContentChangeProperties(
                        type: 'asset',
                        propertyLabel: $this->getPropertyLabel($propertyName, $changedNode)
                    ),
                    changes: new AssetContentChange(
                        original: $originalPropertyValue,
                        changed: $changedPropertyValue
                    )
                );
            } elseif ($originalPropertyValue instanceof \DateTimeInterface || $changedPropertyValue instanceof \DateTimeInterface) {
                $changed = false;
                if (!$changedPropertyValue instanceof \DateTimeInterface || !$originalPropertyValue instanceof \DateTimeInterface) {
                    $changed = true;
                } elseif ($changedPropertyValue->getTimestamp() !== $originalPropertyValue->getTimestamp()) {
                    $changed = true;
                }
                if ($changed) {
                    $contentChanges[$propertyName] = new ContentChangeItem(
                        properties: new ContentChangeProperties(
                            type: 'datetime',
                            propertyLabel: $this->getPropertyLabel($propertyName, $changedNode)
                        ),
                        changes: new DateTimeContentChange(
                            original: $originalPropertyValue,
                            changed: $changedPropertyValue
                        )
                    );
                }
            }
        }
        return ContentChangeItems::fromArray($contentChanges);
    }

    /**
     * Renders a slimmed down representation of a property of the given node. The output will be HTML, but does not
     * contain any markup from the original content.
     *
     * Note: It's clear that this method needs to be extracted and moved to a more universal service at some point.
     * However, since we only implemented diff-view support for this particular controller at the moment, it stays
     * here for the time being. Once we start displaying diffs elsewhere, we should refactor the diff rendering part.
     */
    protected function renderSlimmedDownContent(mixed $propertyValue): string
    {
        $content = '';
        if (is_string($propertyValue)) {
            $contentSnippet = preg_replace('/<br[^>]*>/', "\n", $propertyValue) ?: '';
            $contentSnippet = preg_replace('/<[^>]*>/', ' ', $contentSnippet) ?: '';
            $contentSnippet = str_replace('&nbsp;', ' ', $contentSnippet) ?: '';
            $content = trim(preg_replace('/ {2,}/', ' ', $contentSnippet) ?: '');
        }
        return $content;
    }

    /**
     * Tries to determine a label for the specified property
     */
    protected function getPropertyLabel(string $propertyName, Node $changedNode): string
    {
        $properties = $this->getNodeType($changedNode)->getProperties();
        $label = $properties[$propertyName]['ui']['label'] ?? null;
        if ($label === null) {
            return $propertyName;
        }

        // hack, we use the eel helper here to support the shorthand syntax: PackageKey:Source:trans-unit-id
        return (new TranslationHelper())->translate($label) ?: $label;
    }

    /**
     * A workaround for some missing functionality in the Diff Renderer:
     *
     * This method will check if content in the given diff array is either completely new or has been completely
     * removed and wraps the respective part in <ins> or <del> tags, because the Diff Renderer currently does not
     * do that in these cases.
     *
     * @param array<int|string,mixed> &$diffArray
     */
    protected function postProcessDiffArray(array &$diffArray): void
    {
        foreach ($diffArray as $index => $blocks) {
            foreach ($blocks as $blockIndex => $block) {
                $baseLines = trim(implode('', $block['base']['lines']), " \t\n\r\0\xC2\xA0");
                $changedLines = trim(implode('', $block['changed']['lines']), " \t\n\r\0\xC2\xA0");
                if ($baseLines === '') {
                    foreach ($block['changed']['lines'] as $lineIndex => $line) {
                        $diffArray[$index][$blockIndex]['changed']['lines'][$lineIndex] = '<ins>' . $line . '</ins>';
                    }
                }
                if ($changedLines === '') {
                    foreach ($block['base']['lines'] as $lineIndex => $line) {
                        $diffArray[$index][$blockIndex]['base']['lines'][$lineIndex] = '<del>' . $line . '</del>';
                    }
                }
            }
        }
    }

    /**
     * Creates an array of workspace names and their respective titles which are possible base workspaces
     *
     * If $editedWorkspace is set, this workspace and all its nested workspaces will be excluded from the list of returned workspaces
     *
     * @return array<string,string>
     */
    protected function prepareBaseWorkspaceOptions(
        ContentRepository $contentRepository,
        WorkspaceName|null $editedWorkspaceName
    ): array {
        $user = $this->userService->getCurrentUser();
        $baseWorkspaceOptions = [];
        $workspaces = $contentRepository->findWorkspaces();
        $editedWorkspace = $editedWorkspaceName ? $workspaces->get($editedWorkspaceName) : null;
        if ($editedWorkspace?->baseWorkspaceName !== null) {
            // ensure that the current base workspace is always part of the list even if permissions are not granted
            $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata(
                $contentRepository->id,
                $editedWorkspace->baseWorkspaceName
            );
            $baseWorkspaceOptions[$editedWorkspace->baseWorkspaceName->value] = $workspaceMetadata->title->value;
        }

        foreach ($workspaces as $workspace) {
            if ($editedWorkspaceName !== null) {
                if ($workspace->workspaceName->equals($editedWorkspaceName)) {
                    continue;
                }
                if ($workspaces->getBaseWorkspaces($workspace->workspaceName)->get($editedWorkspaceName) !== null) {
                    continue;
                }
            }
            $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata(
                $contentRepository->id,
                $workspace->workspaceName
            );
            if (!in_array($workspaceMetadata->classification, [WorkspaceClassification::SHARED, WorkspaceClassification::ROOT], true)) {
                continue;
            }
            $permissions = $this->authorizationService->getWorkspacePermissions(
                $contentRepository->id,
                $workspace->workspaceName,
                $this->securityContext->getRoles(),
                $user?->getId()
            );
            if (!$permissions->read) {
                continue;
            }
            $baseWorkspaceOptions[$workspace->workspaceName->value] = $workspaceMetadata->title->value;
        }

        // Sort the base workspaces by title, but make sure the live workspace is always on top
        uksort($baseWorkspaceOptions, static function (string $a, string $b) {
            if ($a === 'live') {
                return -1;
            }
            if ($b === 'live') {
                return 1;
            }
            return strcasecmp($a, $b);
        });

        return $baseWorkspaceOptions;
    }

    private function requireBaseWorkspace(
        Workspace $workspace,
        ContentRepository $contentRepository,
    ): Workspace {
        if ($workspace->isRootWorkspace()) {
            throw new \RuntimeException(sprintf('Workspace %s does not have a base-workspace.', $workspace->workspaceName->value), 1734019485);
        }
        $baseWorkspace = $contentRepository->findWorkspaceByName($workspace->baseWorkspaceName);
        if ($baseWorkspace === null) {
            throw new \RuntimeException(sprintf('Base-workspace %s of %s does not exist.', $workspace->baseWorkspaceName->value, $workspace->workspaceName->value), 1734019720);
        }
        return $baseWorkspace;
    }

    /**
     * @param array<int|string,mixed> $arguments
     */
    public function getModuleLabel(string $id, array $arguments = [], mixed $quantity = null): string
    {
        return $this->translator->translateById(
            $id,
            $arguments,
            $quantity,
            null,
            'Main',
            'Neos.Workspace.Ui'
        ) ?: $id;
    }

    protected function getWorkspaceListItems(
        ContentRepository $contentRepository,
    ): WorkspaceListItems {
        $workspaceListItems = [];
        $allWorkspaces = $contentRepository->findWorkspaces();
        $currentUser = $this->userService->getCurrentUser();
        $roles = $this->securityContext->getRoles();

        // add other, accessible workspaces
        foreach ($allWorkspaces as $workspace) {
            $workspaceMetadata = $this->workspaceService->getWorkspaceMetadata($contentRepository->id, $workspace->workspaceName);
            $workspaceRoleAssignments = $this->workspaceService->getWorkspaceRoleAssignments($contentRepository->id, $workspace->workspaceName);
            $workspacesPermissions = $this->authorizationService->getWorkspacePermissions(
                $contentRepository->id,
                $workspace->workspaceName,
                $roles,
                $currentUser?->getId()
            );

            // ignore root workspaces, because they will not be shown in the UI
            if ($workspace->isRootWorkspace()) {
                continue;
            }

            if ($workspacesPermissions->read === false && (!$workspacesPermissions->manage || $workspaceMetadata->classification === WorkspaceClassification::PERSONAL)) {
                continue;
            }

            $workspaceOwner = $workspaceMetadata->ownerUserId
                ? $this->userService->findUserById($workspaceMetadata->ownerUserId)
                : null;

            $workspaceListItems[$workspace->workspaceName->value] = new WorkspaceListItem(
                $workspace->workspaceName->value,
                $workspaceMetadata->classification->value,
                $workspace->status->value,
                $workspaceMetadata->title->value,
                $workspaceMetadata->description->value,
                $workspace->baseWorkspaceName->value,
                $this->computePendingChanges($workspace, $contentRepository),
                !$allWorkspaces->getDependantWorkspaces($workspace->workspaceName)->isEmpty(),
                $workspace->status === WorkspaceStatus::UP_TO_DATE,
                $workspaceOwner?->getLabel(),
                $workspacesPermissions,
                $workspaceRoleAssignments,
            );
        }
        return WorkspaceListItems::fromArray($workspaceListItems);
    }

    protected function getChangesFromWorkspace(Workspace $selectedWorkspace, ContentRepository $contentRepository): Changes
    {
        return $contentRepository->projectionState(ChangeFinder::class)
            ->findByContentStreamId(
                $selectedWorkspace->currentContentStreamId
            );
    }

    private function addWorkspaceRoleAssignment(WorkspaceName $workspaceName, WorkspaceRoleAssignment $workspaceRoleAssignment): bool
    {
        try {
            // The assignment can fail when an assignment with the same subject already exists for the workspace
            $this->workspaceService->assignWorkspaceRole(
                SiteDetectionResult::fromRequest($this->request->getHttpRequest())->contentRepositoryId,
                $workspaceName,
                $workspaceRoleAssignment
            );
        } catch (\Exception $e) {
            $this->logger->error(
                sprintf(
                    'Failed to assign role %s to %s in workspace %s: %s',
                    $workspaceRoleAssignment->role->value,
                    $workspaceRoleAssignment->subject->value,
                    $workspaceName->value,
                    $e->getMessage()
                )
            );
            return false;
        }
        return true;
    }
}
