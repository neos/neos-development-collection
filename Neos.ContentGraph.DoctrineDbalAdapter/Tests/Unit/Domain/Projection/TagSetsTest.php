<?php

declare(strict_types=1);

namespace Neos\ContentGraph\DoctrineDbalAdapter\Tests\Unit\Domain\Projection;

use Doctrine\DBAL\Connection;
use Neos\ContentGraph\DoctrineDbalAdapter\ContentGraphTableNames;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Projection\TagSets;
use Neos\ContentGraph\DoctrineDbalAdapter\Domain\Repository\TagSetsRepository;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTag;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The database is replaced by an in-memory fake of the tag set table, which mimics
 * `INSERT ... ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)` on the unique hash.
 *
 * @internal
 */
class TagSetsTest extends TestCase
{
    /**
     * @var array<int, array{tags: string, hash: string}>
     */
    private array $rows = [];

    private int $lastInsertId = 0;

    private int $insertStatements = 0;

    private TagSetsRepository $tagSetsRepository;

    private TagSets $tagSets;

    protected function setUp(): void
    {
        $this->rows = [];
        $this->lastInsertId = 0;
        $this->insertStatements = 0;

        $connection = $this->createMock(Connection::class);
        $connection->method('executeStatement')->willReturnCallback(function (string $sql, array $parameters): int {
            $this->insertStatements++;
            foreach ($this->rows as $id => $row) {
                if ($row['hash'] === $parameters['hash']) {
                    $this->lastInsertId = $id;
                    return 2;
                }
            }
            $this->lastInsertId = count($this->rows) + 1;
            $this->rows[$this->lastInsertId] = ['tags' => $parameters['tags'], 'hash' => $parameters['hash']];
            return 1;
        });
        $connection->method('lastInsertId')->willReturnCallback(fn () => (string)$this->lastInsertId);
        $connection->method('fetchAllAssociative')->willReturnCallback(fn () => array_map(
            static fn (int $id, array $row) => ['id' => $id, 'tags' => $row['tags']],
            array_keys($this->rows),
            $this->rows
        ));
        // lookup by hash {@see TagSetsRepository::findOrCreateTagSetId()}
        $connection->method('fetchOne')->willReturnCallback(function (string $sql, array $parameters): int|false {
            foreach ($this->rows as $id => $row) {
                if ($row['hash'] === $parameters['hash']) {
                    return $id;
                }
            }
            return false;
        });

        $this->tagSetsRepository = new TagSetsRepository($connection, ContentGraphTableNames::create(ContentRepositoryId::fromString('default')));
        $this->tagSets = new TagSets($this->tagSetsRepository);
    }

    #[Test]
    public function emptySetIsZeroAndHasNoRow(): void
    {
        self::assertSame(TagSets::EMPTY, $this->tagSetsRepository->findOrCreateTagSetId([]));
        self::assertSame([], $this->rows);
        self::assertSame([], $this->tagSetsRepository->getTagsByTagSetId(TagSets::EMPTY));
    }

    #[Test]
    public function arrayToJsonIsCanonical(): void
    {
        self::assertSame('{"a":null,"b":true}', TagSetsRepository::arrayToJson(['b' => true, 'a' => false]));
        self::assertSame(TagSetsRepository::arrayToJson(['b' => true, 'a' => false]), TagSetsRepository::arrayToJson(['a' => false, 'b' => true]));
        self::assertSame(TagSetsRepository::hash(TagSetsRepository::arrayToJson(['b' => true, 'a' => false])), TagSetsRepository::hash(TagSetsRepository::arrayToJson(['a' => false, 'b' => true])));
        self::assertNotSame(TagSetsRepository::hash(TagSetsRepository::arrayToJson(['a' => true])), TagSetsRepository::hash(TagSetsRepository::arrayToJson(['a' => false])));
        self::assertSame(md5('{"a":true}'), TagSetsRepository::hash(TagSetsRepository::arrayToJson(['a' => true])));
        self::assertSame('{}', TagSetsRepository::arrayToJson([]));
    }

    #[Test]
    public function arrayFromJsonIsTheInverseOfArrayToJson(): void
    {
        $tags = ['custom' => true, 'disabled' => false, 'removed' => true];
        self::assertSame(TagSetsRepository::arrayToJson($tags), TagSetsRepository::arrayToJson(TagSetsRepository::arrayFromJson(TagSetsRepository::arrayToJson($tags))));

        self::assertSame(['custom' => true, 'disabled' => false], TagSetsRepository::arrayFromJson('{"custom": true, "disabled": null}'));
    }

    #[Test]
    public function equalSetsAreInternedOnce(): void
    {
        $first = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['disabled'], ['removed']));
        $second = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['disabled'], ['removed']));
        $other = $this->tagSetsRepository->findOrCreateTagSetId(self::tags([], ['disabled', 'removed']));

        self::assertSame($first, $second);
        self::assertNotSame($first, $other);
        self::assertCount(2, $this->rows);
        self::assertSame(self::tags(['disabled'], ['removed']), $this->tagSetsRepository->getTagsByTagSetId($first));
    }

    #[Test]
    public function unknownIdsAreLoadedFromTheDatabase(): void
    {
        $disabled = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['disabled'], []));
        $removed = $this->tagSetsRepository->findOrCreateTagSetId(self::tags([], ['removed']));
        $this->tagSetsRepository->reset();

        self::assertSame(self::tags(['disabled'], []), $this->tagSetsRepository->getTagsByTagSetId($disabled));
        self::assertSame(self::tags([], ['removed']), $this->tagSetsRepository->getTagsByTagSetId($removed));
    }

    #[Test]
    public function aMissingIdFails(): void
    {
        $this->expectExceptionCode(1794399401);
        $this->tagSetsRepository->getTagsByTagSetId(42);
    }

    #[Test]
    public function internOfAnExistingSetDoesNotInsert(): void
    {
        $first = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['disabled'], []));
        self::assertSame(1, $this->insertStatements);

        self::assertSame($first, $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['disabled'], [])));
        self::assertSame(1, $this->insertStatements);
    }

    #[Test]
    public function withExplicit(): void
    {
        $empty = TagSets::EMPTY;
        $explicit = $this->tagSets->withExplicit($empty, self::tag('a'));
        self::assertSame(self::tags(['a'], []), $this->tagSetsRepository->getTagsByTagSetId($explicit));
        self::assertSame($explicit, $this->tagSets->withExplicit($explicit, self::tag('a')));

        $inherited = $this->tagSetsRepository->findOrCreateTagSetId(self::tags([], ['a']));
        self::assertSame($explicit, $this->tagSets->withExplicit($inherited, self::tag('a')));
    }

    #[Test]
    public function withInheritedNeverOverwritesExistingTags(): void
    {
        $inherited = $this->tagSets->withInherited(TagSets::EMPTY, self::tag('a'));
        self::assertSame(self::tags([], ['a']), $this->tagSetsRepository->getTagsByTagSetId($inherited));
        self::assertSame($inherited, $this->tagSets->withInherited($inherited, self::tag('a')));

        $explicit = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['a'], []));
        self::assertSame($explicit, $this->tagSets->withInherited($explicit, self::tag('a')));
    }

    #[Test]
    public function withoutInheritedKeepsExplicitTags(): void
    {
        $inherited = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['b'], ['a']));
        $withoutA = $this->tagSets->withoutInherited($inherited, self::tag('a'));
        self::assertSame(self::tags(['b'], []), $this->tagSetsRepository->getTagsByTagSetId($withoutA));

        $explicit = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['a'], []));
        self::assertSame($explicit, $this->tagSets->withoutInherited($explicit, self::tag('a')));

        $onlyInherited = $this->tagSetsRepository->findOrCreateTagSetId(self::tags([], ['a']));
        self::assertSame(TagSets::EMPTY, $this->tagSets->withoutInherited($onlyInherited, self::tag('a')));
    }

    #[Test]
    public function withoutExplicitKeepsInheritedTags(): void
    {
        $explicit = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['a'], ['b']));
        $withoutA = $this->tagSets->withoutExplicit($explicit, self::tag('a'));
        self::assertSame(self::tags([], ['b']), $this->tagSetsRepository->getTagsByTagSetId($withoutA));

        $inherited = $this->tagSetsRepository->findOrCreateTagSetId(self::tags([], ['a']));
        self::assertSame($inherited, $this->tagSets->withoutExplicit($inherited, self::tag('a')));
    }

    #[Test]
    public function withExplicitAsInherited(): void
    {
        $explicit = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['a', 'b'], []));
        $result = $this->tagSets->withExplicitAsInherited($explicit, self::tag('a'));
        self::assertSame(self::tags(['b'], ['a']), $this->tagSetsRepository->getTagsByTagSetId($result));
        self::assertSame(TagSets::EMPTY, $this->tagSets->withExplicitAsInherited(TagSets::EMPTY, self::tag('a')));
    }

    #[Test]
    public function asInherited(): void
    {
        self::assertSame(TagSets::EMPTY, $this->tagSets->asInherited(TagSets::EMPTY));

        $mixed = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['a'], ['b']));
        $result = $this->tagSets->asInherited($mixed);
        self::assertSame(self::tags([], ['a', 'b']), $this->tagSetsRepository->getTagsByTagSetId($result));

        // already all inherited: no new set
        $rowCount = count($this->rows);
        self::assertSame($result, $this->tagSets->asInherited($result));
        self::assertCount($rowCount, $this->rows);
    }

    #[Test]
    public function asInheritedWithExplicitTagsOf(): void
    {
        // a is explicit in both and must stay explicit, c is only inherited by the source and must not be copied
        $parent = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['a'], ['b']));
        $source = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['a', 'd'], ['c']));
        $result = $this->tagSets->asInheritedWithExplicitTagsOf($parent, $source);
        self::assertSame(self::tags(['a', 'd'], ['b']), $this->tagSetsRepository->getTagsByTagSetId($result));

        self::assertSame($this->tagSets->asInherited($parent), $this->tagSets->asInheritedWithExplicitTagsOf($parent, TagSets::EMPTY));
        $onlyExplicit = $this->tagSets->asInheritedWithExplicitTagsOf(TagSets::EMPTY, $source);
        self::assertSame(self::tags(['a', 'd'], []), $this->tagSetsRepository->getTagsByTagSetId($onlyExplicit));
    }

    #[Test]
    public function containsAndTagLists(): void
    {
        $tagSetId = $this->tagSetsRepository->findOrCreateTagSetId(self::tags(['a'], ['b']));

        self::assertTrue($this->tagSets->contains($tagSetId, self::tag('a')));
        self::assertTrue($this->tagSets->contains($tagSetId, self::tag('b')));
        self::assertFalse($this->tagSets->contains($tagSetId, self::tag('c')));
        self::assertTrue($this->tagSets->containsExplicit($tagSetId, self::tag('a')));
        self::assertFalse($this->tagSets->containsExplicit($tagSetId, self::tag('b')));
        self::assertTrue($this->tagSets->containsInherited($tagSetId, self::tag('b')));
        self::assertFalse($this->tagSets->containsInherited($tagSetId, self::tag('a')));

        self::assertSame(['a', 'b'], array_map(static fn (SubtreeTag $tag) => $tag->value, $this->tagSets->allTags($tagSetId)));
        self::assertSame(['b'], array_map(static fn (SubtreeTag $tag) => $tag->value, $this->tagSets->inheritedTags($tagSetId)));
        self::assertSame([], $this->tagSets->allTags(TagSets::EMPTY));
    }

    #[Test]
    public function jsonPath(): void
    {
        self::assertSame('$."disabled"', TagSets::jsonPath(self::tag('disabled')));
    }

    /**
     * @param list<string> $explicit
     * @param list<string> $inherited
     * @return array<string, bool> sorted by tag
     */
    private static function tags(array $explicit, array $inherited): array
    {
        $tags = array_fill_keys($explicit, true) + array_fill_keys($inherited, false);
        ksort($tags);
        return $tags;
    }

    private static function tag(string $value): SubtreeTag
    {
        return SubtreeTag::fromString($value);
    }
}
