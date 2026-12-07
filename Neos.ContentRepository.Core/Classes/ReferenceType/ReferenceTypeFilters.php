<?php

declare(strict_types=1);

namespace Neos\ContentRepository\Core\ReferenceType;

use Neos\Utility\Arrays;

/**
 * Filters to reduce the amount of available reference types.
 *
 * @api
 */
final readonly class ReferenceTypeFilters
{
    private function __construct(
        public bool $includeWildcard,
        public bool $includeAbstract,
        public ReferenceTypeNameSet $explicitlyIncludedReferenceTypeNames,
        public ReferenceTypeNameSet $explicitlyExcludedReferenceTypeNames,
    ) {
    }

    public static function create(
        bool $includeWildcard,
        bool $includeAbstract,
        ReferenceTypeNameSet $explicitlyIncludedReferenceTypeNames,
        ReferenceTypeNameSet $explicitlyExcludedReferenceTypeNames,
    ): self {
        return new self(
            includeWildcard: $includeWildcard,
            includeAbstract: $includeAbstract,
            explicitlyIncludedReferenceTypeNames: $explicitlyIncludedReferenceTypeNames,
            explicitlyExcludedReferenceTypeNames: $explicitlyExcludedReferenceTypeNames,
        );
    }

    public static function fromFilterString(string $serializedFilters): self
    {
        $explicitlyAllowedReferenceTypeNames = [];
        $explicitlyDisallowedReferenceTypeNames = [];

        $referenceTypeFilterParts = Arrays::trimExplode(',', $serializedFilters);
        foreach ($referenceTypeFilterParts as $referenceTypeFilterPart) {
            if (\str_starts_with($referenceTypeFilterPart, '!')) {
                $negate = true;
                $referenceTypeFilterPart = \mb_substr($referenceTypeFilterPart, 1);
            } else {
                $negate = false;
            }

            if ($negate) {
                $explicitlyDisallowedReferenceTypeNames[] = $referenceTypeFilterPart;
            } else {
                $explicitlyAllowedReferenceTypeNames[] = $referenceTypeFilterPart;
            }
        }

        return new self(
            includeWildcard: false,
            includeAbstract: false,
            explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray($explicitlyAllowedReferenceTypeNames),
            explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray($explicitlyDisallowedReferenceTypeNames),
        );
    }
}
