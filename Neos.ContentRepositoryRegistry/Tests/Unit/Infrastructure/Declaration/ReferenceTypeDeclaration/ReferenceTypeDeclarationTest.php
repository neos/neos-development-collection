<?php

declare(strict_types=1);

namespace Neos\ContentRepositoryRegistry\Tests\Unit\Infrastructure\Declaration\ReferenceTypeDeclaration;

use Neos\ContentRepository\Core\Feature\NodeModification\Dto\PropertyScope;
use Neos\ContentRepositoryRegistry\Infrastructure\Declaration\Exception\ReferenceTypeDeclarationIsInvalid;
use Neos\ContentRepositoryRegistry\Infrastructure\Declaration\NodeTypeFiltersDeclaration;
use Neos\ContentRepositoryRegistry\Infrastructure\Declaration\PropertyDeclaration;
use Neos\ContentRepositoryRegistry\Infrastructure\Declaration\PropertyDeclarationDictionary;
use Neos\ContentRepositoryRegistry\Infrastructure\Declaration\ReferenceTypeDeclaration\ReferenceTypeConstraintsDeclaration;
use Neos\ContentRepositoryRegistry\Infrastructure\Declaration\ReferenceTypeDeclaration\ReferenceTypeDeclaration;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\ArrayNormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\CollectionTypeDenormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\ScalarNormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\UriNormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\ValueObjectArrayDenormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\ValueObjectBoolDenormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\ValueObjectFloatDenormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\ValueObjectIntDenormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\Normalizer\ValueObjectStringDenormalizer;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyConverter;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyType;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeName;
use Neos\ContentRepository\Core\ReferenceType\ReferenceTypeNameList;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyName;
use Neos\ContentRepository\Core\SharedModel\Property\GenericArrayPropertyMetadata;
use Neos\ContentRepository\Core\SharedModel\Property\PropertyMetadataDictionary;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Serializer;

class ReferenceTypeDeclarationTest extends TestCase
{
    #[DataProvider('creationParametersProvider')]
    public function testCreate(
        ReferenceTypeName $name,
        bool $isAbstract,
        bool $isFinal,
        ReferenceTypeNameList $superTypeNames,
        ReferenceTypeConstraintsDeclaration $constraints,
        PropertyDeclarationDictionary $properties,
        bool $resultExpected,
        ?\Throwable $expectedException,
    ): void {
        $propertyConverter = self::createPropertyConverter();
        try {
            $actualResult = ReferenceTypeDeclaration::create(
                name: $name,
                isAbstract: $isAbstract,
                isFinal: $isFinal,
                superTypeNames: $superTypeNames,
                constraints: $constraints,
                properties: $properties,
                propertyConverter: $propertyConverter,
            );
            $actualException = null;
        } catch (\Throwable $actualException) {
            $actualResult = null;
        }

        if ($resultExpected) {
            Assert::assertInstanceOf(ReferenceTypeDeclaration::class, $actualResult);
        } else {
            Assert::assertNull($actualResult);
        }
        Assert::assertEquals($expectedException, $actualException);
    }

    /**
     * @return iterable<string,array{
     *     name: ReferenceTypeName,
     *     isAbstract: bool,
     *     isFinal: bool,
     *     superTypeNames: ReferenceTypeNameList,
     *     constraints: ReferenceTypeConstraintsDeclaration,
     *     properties: PropertyDeclarationDictionary,
     *     resultExpected: bool,
     *     expectedException: ?\Throwable,
     * }>
     */
    public static function creationParametersProvider(): iterable
    {
        $propertyConverter = self::createPropertyConverter();

        yield 'minimal parameters' => [
            'name' => ReferenceTypeName::fromString('Acme.Site:Reference'),
            'isAbstract' => false,
            'isFinal' => false,
            'superTypeNames' => ReferenceTypeNameList::list(),
            'constraints' => ReferenceTypeConstraintsDeclaration::create(
                sourceNodeTypes: NodeTypeFiltersDeclaration::create(true, []),
                targetNodeTypes: NodeTypeFiltersDeclaration::create(true, []),
            ),
            'properties' => PropertyDeclarationDictionary::create(),
            'resultExpected' => true,
            'expectedException' => null,
        ];

        yield 'maximal parameters' => [
            'name' => ReferenceTypeName::fromString('Acme.Site:Reference'),
            'isAbstract' => false,
            'isFinal' => true,
            'superTypeNames' => ReferenceTypeNameList::list(
                ReferenceTypeName::fromString('Acme.Site:BaseReference')
            ),
            'constraints' => ReferenceTypeConstraintsDeclaration::create(
                sourceNodeTypes: NodeTypeFiltersDeclaration::create(false, ['Acme.Site:SomeNodeType']),
                targetNodeTypes: NodeTypeFiltersDeclaration::create(false, ['Acme.Site:SomeOtherNodeType']),
            ),
            'properties' => PropertyDeclarationDictionary::create(
                PropertyDeclaration::create(
                    name: PropertyName::fromString('text'),
                    type: PropertyType::int(),
                    scope: PropertyScope::SCOPE_NODE_AGGREGATE,
                    defaultValue: 42,
                    metadata: PropertyMetadataDictionary::create([
                        '_catchAll' => GenericArrayPropertyMetadata::create([
                            'foo' => 'baz',
                            'noodle' => 'soup',
                            'wat' => 'atouille',
                            'bool' => true,
                        ]),
                    ]),
                    declaringType: ReferenceTypeName::fromString('Acme.Site:Reference'),
                    propertyConverter: $propertyConverter,
                )
            ),
            'resultExpected' => true,
            'expectedException' => null,
        ];

        yield 'both abstract and final' => [
            'name' => ReferenceTypeName::fromString('Acme.Site:Reference'),
            'isAbstract' => true,
            'isFinal' => true,
            'superTypeNames' => ReferenceTypeNameList::list(),
            'constraints' => ReferenceTypeConstraintsDeclaration::create(
                sourceNodeTypes: NodeTypeFiltersDeclaration::create(true, []),
                targetNodeTypes: NodeTypeFiltersDeclaration::create(true, []),
            ),
            'properties' => PropertyDeclarationDictionary::create(),
            'resultExpected' => false,
            'expectedException' => ReferenceTypeDeclarationIsInvalid::becauseItIsBothAbstractAndFinal(
                ReferenceTypeName::fromString('Acme.Site:Reference')
            ),
        ];
    }

    /**
     * @param array<string,mixed> $values
     */
    #[DataProvider('arrayProvider')]
    public function testFromArray(
        array $values,
        string $name,
        ReferenceTypeDeclaration $expectedResult,
    ): void {
        $propertyConverter = self::createPropertyConverter();

        Assert::assertEquals($expectedResult, ReferenceTypeDeclaration::fromArray($values, $name, $propertyConverter));
    }

    /**
     * @return iterable<string,array{
     *     values: array<string,mixed>,
     *     name: string,
     *     expectedResult: ReferenceTypeDeclaration,
     * }>
     */
    public static function arrayProvider(): iterable
    {
        $propertyConverter = self::createPropertyConverter();

        yield 'minimal values' => [
            'values' => [],
            'name' => 'Acme.Site:Reference',
            'expectedResult' => ReferenceTypeDeclaration::create(
                name: ReferenceTypeName::fromString('Acme.Site:Reference'),
                isAbstract: false,
                isFinal: false,
                superTypeNames: ReferenceTypeNameList::list(),
                constraints: ReferenceTypeConstraintsDeclaration::create(
                    sourceNodeTypes: NodeTypeFiltersDeclaration::create(false, []),
                    targetNodeTypes: NodeTypeFiltersDeclaration::create(false, []),
                ),
                properties: PropertyDeclarationDictionary::create(),
                propertyConverter: $propertyConverter,
            )
        ];

        yield 'maximal values' => [
            'values' => [
                'abstract' => true,
                'superTypes' => [
                    'Acme.Site:BaseReference' => true,
                ],
                'constraints' => [
                    'sourceNodeTypes' => [
                        '*' => true,
                        'Acme.Site:Node' => false,
                    ],
                    'targetNodeTypes' => [
                        'Acme.Site:Node' => true,
                    ],
                ],
                'properties' => [
                    'text' => [
                        'type' => 'string',
                        'scope' => 'nodeAggregate',
                        'defaultValue' => 'my text',
                        'custom' => [
                            'someKey' => 'someValue'
                        ],
                    ],
                ],
            ],
            'name' => 'Acme.Site:Reference',
            'expectedResult' => ReferenceTypeDeclaration::create(
                name: ReferenceTypeName::fromString('Acme.Site:Reference'),
                isAbstract: true,
                isFinal: false,
                superTypeNames: ReferenceTypeNameList::list(
                    ReferenceTypeName::fromString('Acme.Site:BaseReference'),
                ),
                constraints: ReferenceTypeConstraintsDeclaration::create(
                    sourceNodeTypes: NodeTypeFiltersDeclaration::create(true, ['Acme.Site:Node' => false]),
                    targetNodeTypes: NodeTypeFiltersDeclaration::create(false, ['Acme.Site:Node' => true]),
                ),
                properties: PropertyDeclarationDictionary::create(
                    PropertyDeclaration::create(
                        name: PropertyName::fromString('text'),
                        type: PropertyType::string(),
                        scope: PropertyScope::SCOPE_NODE_AGGREGATE,
                        defaultValue: 'my text',
                        metadata: PropertyMetadataDictionary::create([
                            '_catchAll' => GenericArrayPropertyMetadata::create([
                                'custom' => [
                                    'someKey' => 'someValue'
                                ],
                            ]),
                        ]),
                        declaringType: ReferenceTypeName::fromString('Acme.Site:Reference'),
                        propertyConverter: $propertyConverter,
                    )
                ),
                propertyConverter: $propertyConverter,
            )
        ];
    }

    private static function createPropertyConverter(): PropertyConverter
    {
        return new PropertyConverter(
            new Serializer([
                new DateTimeNormalizer(),
                new ScalarNormalizer(),
                new BackedEnumNormalizer(),
                new ArrayNormalizer(),
                new UriNormalizer(),
                new ValueObjectArrayDenormalizer(),
                new ValueObjectBoolDenormalizer(),
                new ValueObjectFloatDenormalizer(),
                new ValueObjectIntDenormalizer(),
                new ValueObjectStringDenormalizer(),
                new CollectionTypeDenormalizer()
            ])
        );
    }
}
