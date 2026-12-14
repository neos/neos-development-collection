<?php

declare(strict_types=1);

namespace Neos\ContentRepository\NodeMigration\Command;

use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePointSet;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyName;

class NodeMigrationFilter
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
    public function forFilterFactory(): array
    {
        return [
            'type' => $this->type,
            'settings' => $this->settings,
        ];
    }

    public static function dimensionSpacePoints(DimensionSpacePointSet $points, bool $includeSpecializations = false): self
    {
        return new self(
            'DimensionSpacePoints',
            [
                'points' => array_values(array_map(fn (DimensionSpacePoint $point) => ($point->coordinates), $points->points)),
                'includeSpecializations' => $includeSpecializations,
            ]
        );
    }

    public static function nodeName(string|NodeName $nodeName): self
    {
        return new self(
            'NodeName',
            ['nodeName' => $nodeName instanceof NodeName ? $nodeName->value : $nodeName]
        );
    }

    public static function nodeType(string|NodeTypeName $nodeType, bool $withSubTypes = false, bool $exclude = false): self
    {
        return new self(
            'NodeType',
            [
                'nodeType' => $nodeType instanceof NodeTypeName ? $nodeType->value : $nodeType,
                'withSubTypes' => $withSubTypes,
                'exclude' => $exclude,
            ],
        );
    }

    public static function propertyNotEmpty(string|PropertyName $propertyName): self
    {
        return new self(
            'PropertyNotEmpty',
            ['propertyName' => $propertyName instanceof PropertyName ? $propertyName->value : $propertyName],
        );
    }

    public static function propertyValue(string|PropertyName $propertyName, string $serializedValue): self
    {
        return new self(
            'PropertyValue',
            [
                'propertyName' => $propertyName instanceof PropertyName ? $propertyName->value : $propertyName,
                'serializedValue' => $serializedValue,
            ],
        );
    }
}
