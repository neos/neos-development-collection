<?php

/*
 * This file is part of the Neos.ContentRepository.Core package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

declare(strict_types=1);

namespace Neos\ContentRepository\Core\SharedModel\Exception;

use Neos\ContentRepository\Core\SharedModel\Workspace\Workspace;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepository\Core\SharedModel\Workspace\Workspaces;

/**
 * The exception to be thrown if a workspace still has dependent workspaces
 *
 * @api
 */
final class WorkspaceHasDependentWorkspaces extends \RuntimeException
{
    public static function butWasNotSupposedTo(WorkspaceName $workspaceName, Workspaces $dependentWorkspaces): self
    {
        return new self(
            sprintf(
                'The workspace "%s" cannot be deleted because the following workspaces are based on it: %s',
                $workspaceName->value,
                implode(
                    ', ',
                    $dependentWorkspaces->map(fn (Workspace $workspace): string => $workspace->workspaceName->value)
                )
            ),
            1796247029
        );
    }
}
