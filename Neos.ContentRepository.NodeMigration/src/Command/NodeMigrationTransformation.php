<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Command;

use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyName;

class NodeMigrationTransformation
{
    /**
     * @param array<string,mixed> $settings
     */
    public function __construct(
        public readonly string $type,
        public readonly array $settings,
    ) {
    }

    /**
     * @return array{type: string, settings: array<string,mixed>}
     */
    public function forTransformationFactory(): array
    {
        return [
            'type' => $this->type,
            'settings' => $this->settings,
        ];
    }
    public static function addDimensionShineThrough(DimensionSpacePoint $from, DimensionSpacePoint $to): self
    {
        return new self(
            'AddDimensionShineThrough',
            ['from' => $from->coordinates, 'to' => $to->coordinates]
        );
    }

    public static function addNewProperty(string|PropertyName $newPropertyName, string $type, mixed $serializedValue): self
    {
        return new self(
            'AddNewProperty',
            [
                'newPropertyName' => $newPropertyName instanceof PropertyName ? $newPropertyName->value : $newPropertyName,
                'type' => $type,
                'serializedValue' => $serializedValue,
            ]
        );
    }

    public static function changeNodeType(string|NodeTypeName $newType, bool $forceDeleteNonMatchingChildren = false): self
    {
        return new self(
            'ChangeNodeType',
            [
                'newType' => $newType instanceof NodeTypeName ? $newType->value : $newType,
                'forceDeleteNonMatchingChildren' => $forceDeleteNonMatchingChildren,
            ],
        );
    }
    public static function changePropertyTypeFromScalarToBackedEnum(string|PropertyName $property): self
    {
        return new self(
            'ChangePropertyTypeFromScalarToBackedEnum',
            ['property' => $property instanceof PropertyName ? $property->value : $property],
        );
    }

    public static function changePropertyValue(
        string|PropertyName $property,
        ?string $newSerializedValue = null,
        ?string $search = null,
        ?string $replace = null,
        ?string $currentValuePlaceholder = null
    ): self {
        return new self(
            'ChangePropertyValue',
            array_filter([
                'property' => $property instanceof PropertyName ? $property->value : $property,
                'newSerializedValue' => $newSerializedValue,
                'search' => $search,
                'replace' => $replace,
                'currentValuePlaceholder' => $currentValuePlaceholder,
            ], fn (mixed $value): bool => $value !== null, ),
        );
    }
    public static function moveDimensionSpacePoint(DimensionSpacePoint $from, DimensionSpacePoint $to): self
    {
        return new self(
            'MoveDimensionSpacePoint',
            ['from' => $from->coordinates, 'to' => $to->coordinates],
        );
    }
    public static function removeNode(DimensionSpacePoint $overriddenDimensionSpacePoint): self
    {
        return new self(
            'RemoveNode',
            ['overriddenDimensionSpacePoint' => $overriddenDimensionSpacePoint->coordinates],
        );
    }
    public static function removeProperty(string|PropertyName $property): self
    {
        return new self(
            'RemoveProperty',
            ['property' => $property instanceof PropertyName ? $property->value : $property],
        );
    }
    public static function renameNodeAggregate(string|NodeName $newNodeName): self
    {
        return new self(
            'RenameNodeAggregate',
            ['newNodeName' => $newNodeName instanceof NodeName ? $newNodeName->value : $newNodeName],
        );
    }
    public static function renameProperty(string|PropertyName $from, string|PropertyName $to): self
    {
        return new self(
            'RenameProperty',
            [
                'from' => $from instanceof PropertyName ? $from->value : $from,
                'to' => $to instanceof PropertyName ? $to->value : $to,
            ],
        );
    }
    public static function stripTagsOnProperty(string|PropertyName $property): self
    {
        return new self(
            'StripTagsOnProperty',
            ['property' => $property instanceof PropertyName ? $property->value : $property],
        );
    }
    public static function updateRootNodeAggregateDimensions(string|NodeTypeName $nodeType): self
    {
        return new self(
            'UpdateRootNodeAggregateDimensions',
            ['nodeType' => $nodeType instanceof NodeTypeName ? $nodeType->value : $nodeType],
        );
    }
}
