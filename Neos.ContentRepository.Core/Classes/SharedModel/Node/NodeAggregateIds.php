<?php

/*
 * This file is part of the Neos.ContentRepository package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

declare(strict_types=1);

namespace Neos\ContentRepository\Core\SharedModel\Node;

use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\Projection\ContentGraph\Nodes;

/**
 * An immutable collection of unique NodeAggregateIds
 *
 * @implements \IteratorAggregate<string|int,NodeAggregateId>
 * @api
 */
final class NodeAggregateIds implements \IteratorAggregate, \Countable, \JsonSerializable
{
    /**
     * Indexed by their value to enforce uniqueness
     *
     * @var array<string|int,NodeAggregateId>
     */
    private array $nodeAggregateIds;

    private function __construct(NodeAggregateId ...$nodeAggregateIds)
    {
        $nodeAggregateIdsByValue = [];
        foreach ($nodeAggregateIds as $nodeAggregateId) {
            $nodeAggregateIdsByValue[$nodeAggregateId->value] = $nodeAggregateId;
        }
        $this->nodeAggregateIds = $nodeAggregateIdsByValue;
    }

    public static function createEmpty(): self
    {
        return new self();
    }

    public static function create(NodeAggregateId ...$nodeAggregateIds): self
    {
        return self::fromArray($nodeAggregateIds);
    }

    /**
     * @param array<string|int,string|NodeAggregateId> $array
     */
    public static function fromArray(array $array): self
    {
        return new self(...array_map(
            static fn (string|NodeAggregateId $nodeAggregateId) => is_string($nodeAggregateId) ? NodeAggregateId::fromString($nodeAggregateId) : $nodeAggregateId,
            array_values($array),
        ));
    }

    public static function fromJsonString(string $jsonString): self
    {
        try {
            return self::fromArray(json_decode($jsonString, true, 512, JSON_THROW_ON_ERROR));
        } catch (\JsonException $e) {
            throw new \RuntimeException(
                sprintf('Failed to JSON-decode "%s": %s', $jsonString, $e->getMessage()),
                1782715607,
                $e
            );
        }
    }

    public static function fromNodes(Nodes $nodes): self
    {
        return self::fromArray($nodes->map(
            fn (Node $node): NodeAggregateId => $node->aggregateId,
        ));
    }

    public function merge(self $other): self
    {
        return self::fromArray([
            ...array_values($this->nodeAggregateIds),
            ...array_values($other->nodeAggregateIds),
        ]);
    }

    public function contain(NodeAggregateId $nodeAggregateId): bool
    {
        return array_key_exists($nodeAggregateId->value, $this->nodeAggregateIds);
    }

    /**
     * @return list<NodeAggregateId>
     */
    public function jsonSerialize(): array
    {
        return array_values($this->nodeAggregateIds);
    }

    public function toJson(): string
    {
        return \json_encode($this, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<int,string>
     */
    public function toStringArray(): array
    {
        return array_map(strval(...), array_keys($this->nodeAggregateIds));
    }

    public function getIterator(): \Traversable
    {
        // FIXME use array_values($this->nodeAggregateIds); with Neos 10.0 as exposing the internal int or string id representation is not reliable and internal
        yield from $this->nodeAggregateIds;
    }

    /**
     * @template T
     * @param \Closure(NodeAggregateId $nodeAggregateId): T $callback
     * @return list<T>
     */
    public function map(\Closure $callback): array
    {
        return array_map($callback, array_values($this->nodeAggregateIds));
    }

    public function count(): int
    {
        return count($this->nodeAggregateIds);
    }

    public function isEmpty(): bool
    {
        return $this->nodeAggregateIds === [];
    }
}
