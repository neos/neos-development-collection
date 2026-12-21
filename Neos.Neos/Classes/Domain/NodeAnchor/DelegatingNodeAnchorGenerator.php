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

use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;

/**
 * The default node anchor generator: it uses the "anchor" expression configured for the node type
 * of the given node and falls back to the node aggregate id.
 *
 * The resulting anchor is always a valid HTML id, so that it can be used as "id" attribute
 * in the markup and as fragment of links pointing to that node.
 *
 * @internal please reference the interface {@see NodeAnchorGeneratorInterface} instead.
 */
#[Flow\Scope("singleton")]
final readonly class DelegatingNodeAnchorGenerator implements NodeAnchorGeneratorInterface
{
    /**
     * Prefix that is prepended to anchors that would not be a valid HTML id otherwise.
     */
    private const HTML_ID_PREFIX = 'anchor-';

    public function __construct(
        private ContentRepositoryRegistry $contentRepositoryRegistry,
        private ObjectManagerInterface $objectManager
    ) {
    }

    public function getAnchor(Node $node): string
    {
        $nodeTypeManager = $this->contentRepositoryRegistry->get($node->contentRepositoryId)->getNodeTypeManager();
        $nodeType = $nodeTypeManager->getNodeType($node->nodeTypeName)
            ?? $nodeTypeManager->getNodeType(NodeTypeNameFactory::forFallback());
        $generator = $this->getDelegatedGenerator($nodeType);
        if ($generator instanceof DelegatingNodeAnchorGenerator) {
            throw new \RuntimeException(
                'Recursion detected, cannot specify DelegatingNodeAnchorGenerator as generatorClass for the'
                . ' node anchor as this is the default.',
                1797841986
            );
        }
        return $this->renderAnchor($generator, $node);
    }

    /**
     * Renders the anchor of the given node and makes sure that it can be used as HTML id.
     */
    private function renderAnchor(NodeAnchorGeneratorInterface $generator, Node $node): string
    {
        $anchor = $generator->getAnchor($node);
        if (preg_match('/^[a-zA-Z]/', $anchor) !== 1) {
            // An HTML id has to start with a letter, otherwise it cannot be used as fragment or CSS selector target.
            $anchor = self::HTML_ID_PREFIX . $anchor;
        }
        return $anchor;
    }

    private function getDelegatedGenerator(?NodeType $nodeType): NodeAnchorGeneratorInterface
    {
        if ($nodeType?->hasConfiguration('anchor.generatorClass')) {
            $generatorClassName = $nodeType->getConfiguration('anchor.generatorClass');
            if (!is_string($generatorClassName) || $generatorClassName === '') {
                throw new \InvalidArgumentException(sprintf(
                    'The "anchor.generatorClass" option of node type "%s" must contain a class name, got "%s"',
                    $nodeType->name->value,
                    get_debug_type($generatorClassName)
                ), 1797844307);
            }
            $generator = $this->objectManager->get($generatorClassName);
            if (!$generator instanceof NodeAnchorGeneratorInterface) {
                throw new \InvalidArgumentException(sprintf(
                    'Configured class "%s" does not implement the required %s',
                    $generatorClassName,
                    NodeAnchorGeneratorInterface::class
                ), 1797841987);
            }
            return $generator;
        }

        $anchorExpression = $nodeType?->getConfiguration('anchor');
        if (is_string($anchorExpression)) {
            $generator = $this->objectManager->get(ExpressionBasedNodeAnchorGenerator::class);
            $generator->setExpression($anchorExpression);
            return $generator;
        }

        return new class () implements NodeAnchorGeneratorInterface {
            public function getAnchor(Node $node): string
            {
                return $node->aggregateId->value;
            }
        };
    }
}
