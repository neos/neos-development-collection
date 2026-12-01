<?php

declare(strict_types=1);

namespace Neos\Neos\Controller;

/*
 * This file is part of the Neos.Neos package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Neos\Flow\Http\Helper\SecurityHelper;

/**
 * A trait for action controllers whose actions change state.
 *
 * Flow only enforces CSRF protection for requests with an unsafe HTTP method,
 * so actions with side effects must not be executable with a safe method (GET, HEAD).
 * Call {@see requireUnsafeHttpMethod()} at the beginning of every such action.
 */
trait RequireUnsafeHttpMethodTrait
{
    /**
     * Stops the current action with a "405 Method Not Allowed" response if the
     * request uses a safe HTTP method (GET, HEAD), which skips the CSRF protection.
     */
    protected function requireUnsafeHttpMethod(): void
    {
        if (SecurityHelper::hasSafeMethod($this->request->getHttpRequest())) {
            $this->throwStatus(405, 'Method Not Allowed');
        }
    }
}
