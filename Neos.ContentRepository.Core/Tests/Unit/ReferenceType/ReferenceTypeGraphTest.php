<?php

declare(strict_types=1);

namespace Neos\ContentRepository\Core\Tests\Unit\ReferenceType;

use Neos\ContentRepository\Core\NodeType\NodeTypeFilters;
use Neos\ContentRepository\Core\NodeType\NodeTypeNames;
use Neos\ContentRepository\Core\ReferenceType\ReferenceType;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeConstraints;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeDistances;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeFilters;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeGraph;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeName;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeNameList;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeNameSet;
use Neos\ContentRepository\Core\SharedModel\Property\PropertyDictionary;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReferenceTypeGraphTest extends TestCase
{
    #[DataProvider('constraintProvider')]
    public function testGetReferenceTypesMatchingConstraints(
        ReferenceTypeFilters $constraints,
        ReferenceTypeNameSet $expectedResult,
    ): void {
        Assert::assertEquals(
            $expectedResult,
            self::createConstraintCheckSubject()->getReferenceTypesMatchingFilters($constraints)->toNames(),
        );
    }

    /**
     * @return iterable<string,array{
     *     constraints: ReferenceTypeFilters,
     *     expectedResult: ReferenceTypeNameSet,
     * }>
     */
    public static function constraintProvider(): iterable
    {
        yield 'forbidden' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: false,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::create(),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::create(),
            ),
            'expectedResult' => ReferenceTypeNameSet::create(),
        ];

        yield 'unconstrained' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: true,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::create(),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::create(),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:Reference',
                'Acme.Site:ConcreteIntermediary',
                'Acme.Site:Root',
            ]),
        ];

        yield 'everythingAndThenSome' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: true,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:Reference',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::create(),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:Reference',
                'Acme.Site:ConcreteIntermediary',
                'Acme.Site:Root',
            ]),
        ];

        yield 'onlyUndefined' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: false,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:Undefined',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::create(),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([]),
        ];

        yield 'onlyLeaf' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: false,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:Reference',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::create(),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:Reference',
            ]),
        ];

        yield 'onlyIntermediary' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: false,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:ConcreteIntermediary',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::create(),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:Reference',
                'Acme.Site:ConcreteIntermediary',
            ]),
        ];

        yield 'onlyAbstractIntermediary' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: false,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:AbstractIntermediary',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::create(),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:Reference',
            ]),
        ];

        yield 'everythingButTheLeaf' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: true,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:Reference',
                ]),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:ConcreteIntermediary',
                'Acme.Site:Root',
            ]),
        ];

        yield 'everythingButTheIntermediary' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: true,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:ConcreteIntermediary',
                ]),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:Root',
            ]),
        ];

        yield 'bothExplicitWithWildcard' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: true,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:Reference',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:ConcreteIntermediary',
                ]),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:Reference',
                'Acme.Site:Root',
            ]),
        ];

        yield 'bothExplicitWithoutWildcard' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: false,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:Reference',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:ConcreteIntermediary',
                ]),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:Reference',
            ]),
        ];

        yield 'conflictingSuperTypesWithWildcard' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: true,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:ConcreteIntermediary',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:Root',
                ]),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:ConcreteIntermediary',
            ]),
        ];

        yield 'conflictingSuperTypesWithoutWildcard' => [
            'constraints' => ReferenceTypeFilters::create(
                includeWildcard: false,
                explicitlyIncludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:ConcreteIntermediary',
                ]),
                explicitlyExcludedReferenceTypeNames: ReferenceTypeNameSet::fromStringArray([
                    'Acme.Site:Root',
                ]),
            ),
            'expectedResult' => ReferenceTypeNameSet::fromStringArray([
                'Acme.Site:ConcreteIntermediary',
            ]),
        ];
    }

    private static function createConstraintCheckSubject(): ReferenceTypeGraph
    {
        return ReferenceTypeGraph::create(
            declaredSuperTypeNames: [
                'Acme.Site:Reference' => ReferenceTypeNameList::fromStringArray([
                    'Acme.Site:AbstractIntermediary',
                    'Acme.Site:ConcreteIntermediary',
                    'Acme.Site:Root',
                ]),
                'Acme.Site:AbstractIntermediary' => ReferenceTypeNameList::fromStringArray([
                    'Acme.Site:Root',
                ]),
                'Acme.Site:ConcreteIntermediary' => ReferenceTypeNameList::fromStringArray([
                    'Acme.Site:Root',
                ]),
            ],
            superTypeDistances: [
                'Acme.Site:Reference' => ReferenceTypeDistances::create([
                    'Acme.Site:AbstractIntermediary' => 1,
                    'Acme.Site:ConcreteIntermediary' => 1,
                    'Acme.Site:Root' => 1,
                ]),
                'Acme.Site:AbstractIntermediary' => ReferenceTypeDistances::create([
                    'Acme.Site:Root' => 1,
                ]),
                'Acme.Site:ConcreteIntermediary' => ReferenceTypeDistances::create([
                    'Acme.Site:Root' => 1,
                ]),
            ],
            declaredSubTypesNames: [
                'Acme.Site:AbstractIntermediary' => ReferenceTypeNameList::fromStringArray([
                    'Acme.Site:Reference',
                ]),
                'Acme.Site:ConcreteIntermediary' => ReferenceTypeNameList::fromStringArray([
                    'Acme.Site:Reference',
                ]),
                'Acme.Site:Root' => ReferenceTypeNameList::fromStringArray([
                    'Acme.Site:AbstractIntermediary',
                ]),
            ],
            subTypeDistances: [
                'Acme.Site:Root' => ReferenceTypeDistances::create([
                    'Acme.Site:AbstractIntermediary' => 1,
                    'Acme.Site:ConcreteIntermediary' => 1,
                    'Acme.Site:Reference' => 1,
                ]),
                'Acme.Site:AbstractIntermediary' => ReferenceTypeDistances::create([
                    'Acme.Site:Reference' => 1,
                ]),
                'Acme.Site:ConcreteIntermediary' => ReferenceTypeDistances::create([
                    'Acme.Site:Reference' => 1,
                ]),
            ],
            referenceTypes: self::createConstraintCheckSubjectReferenceTypes([
                'Acme.Site:Reference' => false,
                'Acme.Site:AbstractIntermediary' => true,
                'Acme.Site:ConcreteIntermediary' => false,
                'Acme.Site:Root' => false,
            ]),
        );
    }

    /**
     * @param array<string,bool> $parameters
     * @return array<string,ReferenceType>
     */
    private static function createConstraintCheckSubjectReferenceTypes(array $parameters): array
    {
        $referenceTypes = [];
        foreach ($parameters as $name => $isAbstract) {
            $referenceTypes[$name] = self::createConstraintCheckSubjectReferenceType($name, $isAbstract);
        }

        return $referenceTypes;
    }

    private static function createConstraintCheckSubjectReferenceType(string $name, bool $isAbstract): ReferenceType
    {
        return ReferenceType::create(
            name: ReferenceTypeName::fromString($name),
            isAbstract: $isAbstract,
            constraints: ReferenceTypeConstraints::create(
                sourceNodeTypes: NodeTypeFilters::create(
                    isWildcardAllowed: true,
                    includeAbstract: true,
                    explicitlyIncludedNodeTypeNames: NodeTypeNames::createEmpty(),
                    explicitlyExcludedNodeTypeNames: NodeTypeNames::createEmpty()
                ),
                targetNodeTypes: NodeTypeFilters::create(
                    isWildcardAllowed: true,
                    includeAbstract: true,
                    explicitlyIncludedNodeTypeNames: NodeTypeNames::createEmpty(),
                    explicitlyExcludedNodeTypeNames: NodeTypeNames::createEmpty()
                ),
            ),
            properties: PropertyDictionary::create([]),
        );
    }
}
