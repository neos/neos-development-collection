<?php
namespace Neos\Neos\Tests\Unit\Controller;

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
use Neos\Flow\Mvc\Controller\ActionController;
use Neos\Flow\Mvc\Exception\StopActionException;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Neos\Controller\RequireUnsafeHttpMethodTrait;

class RequireUnsafeHttpMethodTraitTest extends UnitTestCase
{
    public function safeHttpMethods(): array
    {
        return [['GET'], ['HEAD']];
    }

    public function unsafeHttpMethods(): array
    {
        return [['POST'], ['PUT'], ['PATCH'], ['DELETE']];
    }

    /**
     * @test
     * @dataProvider safeHttpMethods
     */
    public function safeHttpMethodsAreRejectedWithStatus405(string $httpMethod): void
    {
        $response = new ActionResponse();
        $controller = $this->createController($httpMethod, $response);
        try {
            $controller->stateChangingAction();
            self::fail('Expected a StopActionException');
        } catch (StopActionException $exception) {
            self::assertSame(405, $response->getStatusCode());
            self::assertFalse($controller->actionExecuted);
        }
    }

    /**
     * @test
     * @dataProvider unsafeHttpMethods
     */
    public function unsafeHttpMethodsAreAccepted(string $httpMethod): void
    {
        $response = new ActionResponse();
        $controller = $this->createController($httpMethod, $response);
        $controller->stateChangingAction();
        self::assertTrue($controller->actionExecuted);
        self::assertSame(200, $response->getStatusCode());
    }

    private function createController(string $httpMethod, ActionResponse $response): object
    {
        $actionRequest = ActionRequest::fromHttpRequest(new ServerRequest($httpMethod, 'http://localhost/neos/administration/sites'));
        $controller = new class extends ActionController {
            use RequireUnsafeHttpMethodTrait;

            public bool $actionExecuted = false;

            public function stateChangingAction(): void
            {
                $this->requireUnsafeHttpMethod();
                $this->actionExecuted = true;
            }
        };
        $this->inject($controller, 'request', $actionRequest);
        $this->inject($controller, 'response', $response);
        return $controller;
    }
}
