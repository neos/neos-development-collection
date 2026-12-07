<?php

declare(strict_types=1);

namespace Neos\ContentRepository\Core\Projection\ContentGraph\Filter;

use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\NodeType\NodeTypeCriteria;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\Ordering\Ordering;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\Pagination\Pagination;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\PropertyValue\Criteria\PropertyValueCriteriaInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\PropertyValue\PropertyValueCriteriaParser;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\SearchTerm\SearchTerm;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeGraph;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeNameSet;
use Neos\ContentRepository\Core\SharedModel\Node\ReferenceName;

/**
 * Immutable filter DTO for {@see ContentSubgraphInterface::findBackReferences()}
 *
 * Example:
 *
 * FindBackReferencesFilter::create(referenceName: 'someName');
 *
 * NOTE:
 * "nodeSearchTerm", "nodePropertyValue" and "ordering" are applied for the properties of the target node
 * "referenceSearchTerm" and "referencePropertyValue" are applied to the properties of the reference itself
 *
 * @api for the factory methods; NOT for the inner state.
 */
final readonly class FindBackReferencesFilter
{
    /**
     * @internal (the properties themselves are readonly; only the write-methods are API.
     */
    private function __construct(
        public ?NodeTypeCriteria $nodeTypes,
        public ?ReferenceTypeNameSet $referenceTypes,
        public ?SearchTerm $nodeSearchTerm,
        public ?PropertyValueCriteriaInterface $nodePropertyValue,
        public ?SearchTerm $referenceSearchTerm,
        public ?PropertyValueCriteriaInterface $referencePropertyValue,
        public ?ReferenceName $referenceName,
        public ?Ordering $ordering,
        public ?Pagination $pagination,
    ) {
    }

    /**
     * Creates an instance with the specified filter options
     *
     * Note: The signature of this method might be extended in the future, so it should always be used with named arguments
     * @see https://www.php.net/manual/en/functions.arguments.php#functions.named-arguments
     *
     * @param Ordering|array<string, mixed>|null $ordering
     * @param Pagination|array<string, mixed>|null $pagination
     * @param ReferenceTypeNameSet|null $referenceTypes The _exact_ set of reference types to match against.
     *      Supertypes must be resolved beforehand, e.g. using {@see ReferenceTypeGraph::getReferenceTypesMatchingFilters()}
     */
    public static function create(
        NodeTypeCriteria|string|null $nodeTypes = null,
        SearchTerm|string|null $nodeSearchTerm = null,
        PropertyValueCriteriaInterface|string|null $nodePropertyValue = null,
        SearchTerm|string|null $referenceSearchTerm = null,
        PropertyValueCriteriaInterface|string|null $referencePropertyValue = null,
        ReferenceName|string|null $referenceName = null,
        Ordering|array|null $ordering = null,
        Pagination|array|null $pagination = null,
        ReferenceTypeNameSet|null $referenceTypes = null,
    ): self {
        if (is_string($nodeTypes)) {
            $nodeTypes = NodeTypeCriteria::fromFilterString($nodeTypes);
        }
        if (is_string($nodeSearchTerm)) {
            $nodeSearchTerm = SearchTerm::fulltext($nodeSearchTerm);
        }
        if (is_string($nodePropertyValue)) {
            $nodePropertyValue = PropertyValueCriteriaParser::parse($nodePropertyValue);
        }
        if (is_string($referenceSearchTerm)) {
            $referenceSearchTerm = SearchTerm::fulltext($referenceSearchTerm);
        }
        if (is_string($referencePropertyValue)) {
            $referencePropertyValue = PropertyValueCriteriaParser::parse($referencePropertyValue);
        }
        if (is_string($referenceName)) {
            $referenceName = ReferenceName::fromString($referenceName);
        }
        if (is_array($ordering)) {
            $ordering = Ordering::fromArray($ordering);
        }
        if (is_array($pagination)) {
            $pagination = Pagination::fromArray($pagination);
        }
        return new self($nodeTypes, $referenceTypes, $nodeSearchTerm, $nodePropertyValue, $referenceSearchTerm, $referencePropertyValue, $referenceName, $ordering, $pagination);
    }

    /**
     * Returns a new instance with the specified additional filter options
     *
     * Note: The signature of this method might be extended in the future, so it should always be used with named arguments
     * @see https://www.php.net/manual/en/functions.arguments.php#functions.named-arguments
     *
     * @param Ordering|array<string, mixed>|null $ordering
     * @param Pagination|array<string, mixed>|null $pagination
     */
    public function with(
        NodeTypeCriteria|string|null $nodeTypes = null,
        SearchTerm|string|null $nodeSearchTerm = null,
        PropertyValueCriteriaInterface|string|null $nodePropertyValue = null,
        SearchTerm|string|null $referenceSearchTerm = null,
        PropertyValueCriteriaInterface|string|null $referencePropertyValue = null,
        ReferenceName|string|null $referenceName = null,
        Ordering|array|null $ordering = null,
        Pagination|array|null $pagination = null,
        ReferenceTypeNameSet|null $referenceTypes = null,
    ): self {
        return self::create(
            $nodeTypes ?? $this->nodeTypes,
            $nodeSearchTerm ?? $this->nodeSearchTerm,
            $nodePropertyValue ?? $this->nodePropertyValue,
            $referenceSearchTerm ?? $this->referenceSearchTerm,
            $referencePropertyValue ?? $this->referencePropertyValue,
            $referenceName ?? $this->referenceName,
            $ordering ?? $this->ordering,
            $pagination ?? $this->pagination,
            $referenceTypes ?? $this->referenceTypes,
        );
    }
}
