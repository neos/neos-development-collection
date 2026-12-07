<?php

declare(strict_types=1);

namespace Neos\ContentRepositoryRegistry\Infrastructure\Declaration;

use Neos\ContentRepository\Core\Feature\NodeModification\Dto\PropertyScope;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyConverter;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeName;
use Neos\ContentRepository\Core\SharedModel\Property\Property;
use Neos\ContentRepository\Core\SharedModel\Property\PropertyDictionary;
use Neos\ContentRepositoryRegistry\Infrastructure\Declaration\Exception\SuperTypeConflict;

/**
 * @internal
 * @implements \IteratorAggregate<string,PropertyDeclaration>
 */
final readonly class PropertyDeclarationDictionary implements \IteratorAggregate, \JsonSerializable
{
    /**
     * @param array<string,PropertyDeclaration> $items
     */
    private function __construct(
        public array $items,
    ) {
    }

    public static function create(PropertyDeclaration ...$declarations): self
    {
        $items = [];
        foreach ($declarations as $declaration) {
            $items[$declaration->name->value] = $declaration;
        }
        return new self($items);
    }

    /**
     * @param array<string,array<string,mixed>> $values
     */
    public static function fromArray(
        array $values,
        NodeTypeName|ReferenceTypeName $declaringType,
        PropertyConverter $propertyConverter,
    ): self {
        $items = [];
        foreach ($values as $name => $item) {
            $items[$name] = PropertyDeclaration::fromArray($item, $name, $declaringType, $propertyConverter);
        }
        return new self($items);
    }

    /**
     * @param array<string,list<SuperTypeConflict>> $superTypeConflicts
     * @param-out array<string,list<SuperTypeConflict>> $superTypeConflicts
     */
    public function mergeToSubType(
        self|PropertyDictionary $subTypeProperties,
        array &$superTypeConflicts,
        ReferenceTypeName $referenceTypeName,
        PropertyConverter $propertyConverter,
        ?ReferenceTypeName $previousReferenceTypeName = null,
    ): self {
        if ($subTypeProperties instanceof PropertyDictionary) {
            $subTypeProperties = self::fromPropertyDictionary($subTypeProperties, $propertyConverter);
        }
        $items = $this->items;
        foreach ($subTypeProperties->items as $key => $item) {
            if (array_key_exists($key, $items)) {
                $items[$key] = $items[$key]->mergeToSubType($item, $superTypeConflicts, $referenceTypeName, $previousReferenceTypeName);
            } else {
                $items[$key] = $item;
            }
        }

        return new self($items);
    }

    public static function fromPropertyDictionary(PropertyDictionary $dictionary, PropertyConverter $propertyConverter): self
    {
        return new self(array_map(
            fn (Property $item): PropertyDeclaration => PropertyDeclaration::fromProperty($item, $propertyConverter),
            $dictionary->items,
        ));
    }

    public function toPropertyDictionary(PropertyScope $defaultScope): PropertyDictionary
    {
        return PropertyDictionary::create(array_map(
            fn (PropertyDeclaration $item): Property => $item->toProperty($defaultScope),
            $this->items,
        ));
    }

    public function getIterator(): \Traversable
    {
        yield from $this->items;
    }

    /**
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->items;
    }
}
