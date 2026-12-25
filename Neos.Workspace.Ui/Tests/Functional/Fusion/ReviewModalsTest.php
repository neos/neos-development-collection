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

namespace Neos\Workspace\Ui\Tests\Functional\Fusion;

use GuzzleHttp\Psr7\ServerRequest;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Fusion\View\FusionView;
use Neos\Workspace\Ui\Controller\WorkspaceController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Asserts that the modals for selected changes replace the whole module content,
 * because {@see WorkspaceController::publishOrDiscardNodesAction()} responds with the full review view
 */
class ReviewModalsTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function selectedChangesModals(): iterable
    {
        yield 'discard' => ['confirmDiscardSelectedChanges'];
        yield 'publish' => ['confirmPublishSelectedChanges'];
    }

    #[Test]
    #[DataProvider('selectedChangesModals')]
    public function confirmButtonReplacesTheModuleContent(string $actionName): void
    {
        $this->registerRoute('Workspace module test', 'neos/test/workspace', [
            '@package' => 'Neos.Workspace.Ui',
            '@controller' => 'Workspace',
            '@action' => 'publishOrDiscardNodes',
            '@format' => 'htmx',
        ], true);

        $confirmButton = $this->renderConfirmButton($actionName);

        self::assertStringContainsString('/neos/test/workspace', $confirmButton->getAttribute('hx-post'));
        self::assertSame('#workspace-module-content', $confirmButton->getAttribute('hx-target'));
        self::assertSame('#workspace-module-content', $confirmButton->getAttribute('hx-select'));
        self::assertSame('outerHTML', $confirmButton->getAttribute('hx-swap'));
    }

    private function renderConfirmButton(string $actionName): \DOMElement
    {
        $request = ActionRequest::fromHttpRequest(new ServerRequest('GET', 'http://localhost/'));
        $request->setControllerObjectName(WorkspaceController::class);
        $request->setControllerActionName($actionName);

        $view = new FusionView();
        $view->setFusionPathPatterns([
            'resource://Neos.Neos/Private/Fusion',
            'resource://Neos.Fusion/Private/Fusion',
            'resource://Neos.Fusion.Form/Private/Fusion',
            'resource://Neos.Workspace.Ui/Private/Fusion',
        ]);
        $view->assign('request', $request);
        $view->assign('workspaceName', 'user-editor');

        $document = new \DOMDocument();
        $document->loadHTML($view->render()->getContents(), LIBXML_NOERROR);
        $buttons = (new \DOMXPath($document))->query('//button[@hx-post]');
        self::assertCount(1, $buttons);

        return $buttons->item(0);
    }
}
