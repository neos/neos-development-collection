<?php

/*
 * This file is part of the Neos.ContentGraph.DoctrineDbalAdapter package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

declare(strict_types=1);

namespace Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection;

use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Repository\TagSetsRepository;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTag;

/**
 * Operations on the interned subtree tag sets: each takes the id of a tag set and returns the id of the resulting one.
 * Loading, storing and caching of tag sets is up to the {@see TagSetsRepository}.
 *
 * Each hierarchy relation references exactly one tag set via its `tagsetid` column. A tag set is the full set of
 * subtree tags of that relation, explicit and inherited. Tag sets are immutable, so changing the tags of a relation
 * means pointing it to another tag set id.
 *
 * The empty set is {@see self::EMPTY} and has no row.
 *
 * Internally a tag set is handled as array `array<string, bool>`: tag => true (explicit) or false (inherited).
 *
 * @internal
 */
final readonly class TagSets
{
    public const int EMPTY = 0;

    public function __construct(
        private TagSetsRepository $tagSetsRepository,
    ) {
    }

    public function contains(int $tagSetId, SubtreeTag $tag): bool
    {
        return array_key_exists($tag->value, $this->tagSetsRepository->getTagsByTagSetId($tagSetId));
    }

    public function containsExplicit(int $tagSetId, SubtreeTag $tag): bool
    {
        return ($this->tagSetsRepository->getTagsByTagSetId($tagSetId)[$tag->value] ?? false) === true;
    }

    public function containsInherited(int $tagSetId, SubtreeTag $tag): bool
    {
        return ($this->tagSetsRepository->getTagsByTagSetId($tagSetId)[$tag->value] ?? true) === false;
    }

    /**
     * All tags of the set, explicit and inherited
     *
     * @return list<SubtreeTag>
     */
    public function allTags(int $tagSetId): array
    {
        return array_map(
            static fn (string $tag) => SubtreeTag::fromString($tag),
            array_map('strval', array_keys($this->tagSetsRepository->getTagsByTagSetId($tagSetId)))
        );
    }

    /**
     * Only the inherited tags of the set
     *
     * @return list<SubtreeTag>
     */
    public function inheritedTags(int $tagSetId): array
    {
        return array_map(
            static fn (string $tag) => SubtreeTag::fromString($tag),
            array_map('strval', array_keys(array_filter($this->tagSetsRepository->getTagsByTagSetId($tagSetId), static fn (bool $explicit) => !$explicit)))
        );
    }

    /**
     * The tag becomes explicit; an inherited tag is turned into an explicit one
     */
    public function withExplicit(int $tagSetId, SubtreeTag $tag): int
    {
        return $this->derive($tagSetId, static fn (array $tags) => self::applyWithExplicit($tags, $tag));
    }

    /**
     * Adds the tag as inherited, unless the set already contains it (explicit or inherited)
     */
    public function withInherited(int $tagSetId, SubtreeTag $tag): int
    {
        return $this->derive($tagSetId, static fn (array $tags) => self::applyWithInherited($tags, $tag));
    }

    /**
     * Removes the tag only if it is inherited; an explicit tag stays
     */
    public function withoutInherited(int $tagSetId, SubtreeTag $tag): int
    {
        return $this->derive($tagSetId, static fn (array $tags) => self::applyWithoutInherited($tags, $tag));
    }

    /**
     * Turns an explicit tag into an inherited one
     */
    public function withExplicitAsInherited(int $tagSetId, SubtreeTag $tag): int
    {
        return $this->derive($tagSetId, static fn (array $tags) => self::applyWithExplicitAsInherited($tags, $tag));
    }

    /**
     * Removes the tag only if it is explicit; an inherited tag stays
     */
    public function withoutExplicit(int $tagSetId, SubtreeTag $tag): int
    {
        return $this->derive($tagSetId, static fn (array $tags) => self::applyWithoutExplicit($tags, $tag));
    }

    /**
     * All tags as inherited, the tag set for a new child of a relation with this tag set
     */
    public function asInherited(int $tagSetId): int
    {
        return $this->derive($tagSetId, static fn (array $tags) => self::applyAsInherited($tags));
    }

    /**
     * All tags of the parent as inherited, plus the explicit tags of the source (which take precedence),
     * the tag set for a copy of the source relation below a new parent
     */
    public function asInheritedWithExplicitTagsOf(int $parentTagSetId, int $sourceTagSetId): int
    {
        $explicitTags = array_filter($this->tagSetsRepository->getTagsByTagSetId($sourceTagSetId));
        return $this->derive($parentTagSetId, static fn (array $tags) => $explicitTags + self::applyAsInherited($tags));
    }

    /**
     * JSON path of a tag for the JSON functions, e.g. `$."disabled"`
     */
    public static function jsonPath(SubtreeTag $tag): string
    {
        return '$."' . $tag->value . '"';
    }

    /**
     * @param array<string, bool> $tags
     * @return array<string, bool>
     */
    public static function applyWithExplicit(array $tags, SubtreeTag $tag): array
    {
        $tags[$tag->value] = true;
        return $tags;
    }

    /**
     * @param array<string, bool> $tags
     * @return array<string, bool>
     */
    public static function applyWithInherited(array $tags, SubtreeTag $tag): array
    {
        if (!array_key_exists($tag->value, $tags)) {
            $tags[$tag->value] = false;
        }
        return $tags;
    }

    /**
     * @param array<string, bool> $tags
     * @return array<string, bool>
     */
    public static function applyWithoutInherited(array $tags, SubtreeTag $tag): array
    {
        if (($tags[$tag->value] ?? true) === false) {
            unset($tags[$tag->value]);
        }
        return $tags;
    }

    /**
     * @param array<string, bool> $tags
     * @return array<string, bool>
     */
    public static function applyWithExplicitAsInherited(array $tags, SubtreeTag $tag): array
    {
        if (($tags[$tag->value] ?? false) === true) {
            $tags[$tag->value] = false;
        }
        return $tags;
    }

    /**
     * @param array<string, bool> $tags
     * @return array<string, bool>
     */
    public static function applyWithoutExplicit(array $tags, SubtreeTag $tag): array
    {
        if (($tags[$tag->value] ?? false) === true) {
            unset($tags[$tag->value]);
        }
        return $tags;
    }

    /**
     * @param array<string, bool> $tags
     * @return array<string, bool>
     */
    public static function applyAsInherited(array $tags): array
    {
        return array_map(static fn () => false, $tags);
    }

    /**
     * @param \Closure(array<string, bool>): array<string, bool> $operation
     */
    private function derive(int $tagSetId, \Closure $operation): int
    {
        $tags = $this->tagSetsRepository->getTagsByTagSetId($tagSetId);
        $derivedTags = $operation($tags);
        // the order of the tags is irrelevant
        if ($derivedTags == $tags) {
            return $tagSetId;
        }
        return $this->tagSetsRepository->findOrCreateTagSetId($derivedTags);
    }
}
