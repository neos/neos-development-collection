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
use Neos\Eel\EelEvaluatorInterface;
use Neos\Eel\Utility;
use Neos\Flow\Annotations as Flow;

/**
 * The expression based node anchor generator that is used as default if an anchor
 * expression is configured for a node type.
 *
 * @internal please reference the interface {@see NodeAnchorGeneratorInterface} instead.
 */
class ExpressionBasedNodeAnchorGenerator implements NodeAnchorGeneratorInterface
{
    #[Flow\Inject]
    protected EelEvaluatorInterface $eelEvaluator;

    /**
     * @var array<string, string>
     */
    #[Flow\InjectConfiguration('anchorGenerator.eel.defaultContext', 'Neos.Neos')]
    protected ?array $defaultContextConfiguration;

    protected string $expression = '${node.aggregateId.value}';

    public function getExpression(): string
    {
        return $this->expression;
    }

    public function setExpression(string $expression): void
    {
        $this->expression = $expression;
    }

    /**
     * Render a node anchor based on an eel expression or return the expression if it is not valid eel.
     *
     * @throws \Neos\Eel\Exception
     */
    public function getAnchor(Node $node): string
    {
        $expression = $this->getExpression();

        if (Utility::parseEelExpression($expression) === null) {
            return $expression;
        }

        return (string)Utility::evaluateEelExpression(
            $expression,
            $this->eelEvaluator,
            ['node' => $node],
            $this->defaultContextConfiguration ?? []
        );
    }
}
