<?php

/*
 * This file is part of the Neos.Neos package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

declare(strict_types=1);

namespace Neos\Neos\Domain\NodeAnchor;

use Neos\ContentRepository\Core\Projection\ContentGraph\Node;

/**
 * Generates the anchor of a node, which is rendered as "id" into the markup and used as the
 * fragment of a link pointing to that node.
 *
 * @internal please reference the interface {@see NodeAnchorGeneratorInterface} instead.
 */
interface NodeAnchorGeneratorInterface
{
    /**
     * Returns the anchor of the given node.
     */
    public function getAnchor(Node $node): string;
}
