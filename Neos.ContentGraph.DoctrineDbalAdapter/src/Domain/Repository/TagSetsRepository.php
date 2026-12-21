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

namespace Neos\ContentGraph\DoctrineDbalAdapter\Domain\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Neos\ContentGraph\DoctrineDbalAdapter\ContentGraphTableNames;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\TagSets;

/**
 * Loads and stores the interned subtree tag sets {@see ContentGraphTableNames::tagSet()}, and caches them in memory.
 * The operations on tag sets are in {@see TagSets}.
 *
 * Tag sets are immutable and append-only. Equal sets are stored only once (interned by hash), so they are shared by
 * any number of hierarchy relations across all content stream layers without any layering of their own.
 *
 * A tag set is passed as `array<string, bool>`: tag => true (explicit) or false (inherited). It is stored sorted by tag,
 * in the JSON shape of {@see \Neos\ContentRepository\Core\Projection\ContentGraph\NodeTags::jsonSerialize()}: `true` for explicit and `null` for inherited tags.
 *
 * Caching: only `id => tags` is kept in memory, as an id never changes its content. The table is never truncated
 * (not even on projection reset), so an id is never reassigned to other tags. Finding the id of a tag set always asks the
 * database, because a cached `hash => id` could point to a row that was rolled back (e.g. {@see \Neos\ContentRepository\Core\Projection\ContentGraph\ContentGraphProjectionInterface::inSimulation()}).
 * An unknown id (created after the cache was filled, e.g. by another process) reloads all tag sets; the table is small.
 *
 * The projection and the read side must share one instance, so that {@see self::reset()} is effective for both.
 *
 * @internal you should never need this in userland code
 */
class TagSetsRepository
{
    /**
     * @var array<int, array<string, bool>>
     */
    private array $tagsRuntimeCache = [];

    public function __construct(
        private readonly Connection $dbal,
        private readonly ContentGraphTableNames $tableNames,
    ) {
    }

    /**
     * @return array<string, bool>
     */
    public function getTagsByTagSetId(int $tagSetId): array
    {
        if ($tagSetId === TagSets::EMPTY) {
            return [];
        }
        if (!isset($this->tagsRuntimeCache[$tagSetId])) {
            $this->fillRuntimeCacheFromDatabase();
        }
        return $this->tagsRuntimeCache[$tagSetId]
            ?? throw new \RuntimeException(sprintf('A tag set with the given id %d was not found in the projection, cannot determine subtree tags.', $tagSetId), 1794399401);
    }

    /**
     * It reads by hash first and only inserts unknown sets, as an `INSERT … ON DUPLICATE KEY UPDATE` is a write and
     * consumes an auto increment value even if the set already exists.
     *
     * @param array<string, bool> $tags
     */
    public function findOrCreateTagSetId(array $tags): int
    {
        $tags = self::canonicalize($tags);
        if ($tags === []) {
            return TagSets::EMPTY;
        }
        $tagsJson = self::arrayToJson($tags);
        $hash = self::hash($tagsJson);
        try {
            $tagSetId = (int)$this->dbal->fetchOne(
                'SELECT id FROM ' . $this->tableNames->tagSet() . ' WHERE hash = :hash',
                ['hash' => $hash]
            );
            if ($tagSetId === TagSets::EMPTY) {
                $this->dbal->executeStatement(
                    'INSERT INTO ' . $this->tableNames->tagSet() . ' (tags, hash) VALUES (:tags, :hash)'
                    . ' ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
                    [
                        'tags' => $tagsJson,
                        'hash' => $hash,
                    ]
                );
                $tagSetId = (int)$this->dbal->lastInsertId();
            }
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to intern tag set %s: %s', $tagsJson, $e->getMessage()), 1794399103, $e);
        }
        if ($tagSetId === TagSets::EMPTY) {
            throw new \RuntimeException(sprintf('Failed to intern tag set %s: no id returned', $tagsJson), 1794399104);
        }
        $this->tagsRuntimeCache[$tagSetId] = $tags;
        return $tagSetId;
    }

    /**
     * Forgets all cached tag sets, must be called if created tag sets were rolled back
     */
    public function reset(): void
    {
        $this->tagsRuntimeCache = [];
    }

    /**
     * Canonical JSON of a tag set: keys sorted, `true` for explicit and `null` for inherited tags
     *
     * @param array<string, bool> $tags
     */
    public static function arrayToJson(array $tags): string
    {
        $tags = self::canonicalize($tags);
        try {
            return json_encode(
                array_map(static fn (bool $explicit) => $explicit ? true : null, $tags),
                JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT
            );
        } catch (\JsonException $e) {
            throw new \RuntimeException(sprintf('Failed to JSON-encode tag set: %s', $e->getMessage()), 1794399102, $e);
        }
    }

    /**
     * md5 (hex) of the canonical JSON {@see arrayToJson()}, like {@see \Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint::$hash};
     * computed in PHP as MySQL and MariaDB normalize stored JSON differently
     */
    public static function hash(string $tagsJson): string
    {
        return md5($tagsJson);
    }

    /**
     * Inverse of {@see arrayToJson()}: `true` for explicit and `null` for inherited tags
     *
     * @return array<string, bool>
     */
    public static function arrayFromJson(string $tagsJson): array
    {
        try {
            $decoded = json_decode($tagsJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(sprintf('Failed to JSON-decode tag set %s: %s', $tagsJson, $e->getMessage()), 1794399107, $e);
        }
        if (!is_array($decoded)) {
            throw new \RuntimeException(sprintf('Tag set JSON must be an object, got %s', $tagsJson), 1794399108);
        }
        $tags = [];
        foreach ($decoded as $tag => $explicit) {
            $tags[(string)$tag] = $explicit === true;
        }
        return self::canonicalize($tags);
    }

    private function fillRuntimeCacheFromDatabase(): void
    {
        try {
            $allTagSets = $this->dbal->fetchAllAssociative('SELECT id, tags FROM ' . $this->tableNames->tagSet());
        } catch (DBALException $e) {
            throw new \RuntimeException(sprintf('Failed to load tag sets from database: %s', $e->getMessage()), 1794399402, $e);
        }
        foreach ($allTagSets as $tagSetRow) {
            // entries are immutable, keep existing ones
            $this->tagsRuntimeCache[(int)$tagSetRow['id']] ??= self::arrayFromJson((string)$tagSetRow['tags']);
        }
    }

    /**
     * @param array<string, bool> $tags
     * @return array<string, bool>
     */
    private static function canonicalize(array $tags): array
    {
        ksort($tags, SORT_STRING);
        return $tags;
    }
}
