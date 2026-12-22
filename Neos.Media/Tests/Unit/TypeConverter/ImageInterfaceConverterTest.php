<?php
namespace Neos\Media\Tests\Unit\TypeConverter;

/*
 * This file is part of the Neos.Media package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\Property\PropertyMappingConfiguration;
use Neos\Flow\Property\TypeConverter\PersistentObjectConverter;
use Neos\Flow\Reflection\ReflectionService;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Media\Domain\Model\Image;
use Neos\Media\Domain\Model\Adjustment\CropImageAdjustment;
use Neos\Media\Domain\Model\ImageInterface;
use Neos\Media\Domain\Model\ImageVariant;
use Neos\Flow\Property\PropertyMapper;
use Neos\Media\TypeConverter\ImageInterfaceConverter;
use Neos\Flow\ResourceManagement\PersistentResource;

/**
 * Testcase for the ImageConverter
 */
class ImageInterfaceConverterTest extends UnitTestCase
{
    /**
     * @var ImageInterfaceConverter
     */
    protected $converter;

    /**
     * @var ReflectionService|MockObject
     */
    protected $mockReflectionService;

    /**
     * @var PersistenceManagerInterface|MockObject
     */
    protected $mockPersistenceManager;

    /**
     * @var ObjectManagerInterface|MockObject
     */
    protected $mockObjectManager;

    /**
     * @return void
     */
    public function setUp(): void
    {
        $this->converter = new ImageInterfaceConverter();
        $this->mockReflectionService = $this->createMock(ReflectionService::class);
        $this->inject($this->converter, 'reflectionService', $this->mockReflectionService);

        $this->mockPersistenceManager = $this->createMock(PersistenceManagerInterface::class);
        $this->inject($this->converter, 'persistenceManager', $this->mockPersistenceManager);

        $this->mockObjectManager = $this->createMock(ObjectManagerInterface::class);
        $this->inject($this->converter, 'objectManager', $this->mockObjectManager);
    }

    #[Test]
    public function checkMetadata()
    {
        self::assertEquals(['string', 'array'], $this->converter->getSupportedSourceTypes());
        self::assertEquals(ImageInterface::class, $this->converter->getSupportedTargetType());
        self::assertEquals(2, $this->converter->getPriority());
    }

    /**
     * @return array
     */
    public static function canConvertFromDataProvider()
    {
        // data providers must be static and cannot build mocks, so the resource is
        // described by a marker that canConvertFromTests() replaces with a mock
        $dummyResource = '__mock:PersistentResource';
        return [
            [['resource' => $dummyResource], Image::class, true],
            [['__identity' => 'foo'], Image::class, false],
            [['resource' => $dummyResource], ImageInterface::class, true],
        ];
    }

    /**
     *
     * @param mixed $source
     * @param string $targetType
     * @param boolean $expected
     */
    #[DataProvider('canConvertFromDataProvider')]
    #[Test]
    public function canConvertFromTests($source, $targetType, $expected)
    {
        if (($source['resource'] ?? null) === '__mock:PersistentResource') {
            $source['resource'] = $this->createMock(PersistentResource::class);
        }
        self::assertEquals($expected, $this->converter->canConvertFrom($source, $targetType));
    }

    #[Test]
    public function convertFromReturnsNullIfResourcePropertyIsNotConverted()
    {
        $this->mockObjectManager->expects(self::any())->method('getClassNameByObjectName')->willReturnCallback(function ($objectType) {
            return $objectType;
        });
        $configuration = new PropertyMappingConfiguration();
        $configuration->setTypeConverterOption(ImageInterfaceConverter::class, PersistentObjectConverter::CONFIGURATION_CREATION_ALLOWED, true);

        self::assertNull($this->converter->convertFrom([], Image::class, [], $configuration));
    }

    #[Test]
    public function changedAdjustmentsOfAnExistingImageVariantAreUpdated()
    {
        $imageVariant = $this->imageVariantWithNewAdjustment();
        $this->mockPersistenceManager->method('isNewObject')->with($imageVariant)->willReturn(false);

        // Refreshing the variant replaces its resource and removes the old one. Unless the
        // variant is updated as well, the old resource is deleted while the variant still
        // references it.
        $this->mockPersistenceManager->expects(self::once())->method('update')->with($imageVariant);

        $this->applyTypeSpecificHandling($imageVariant);
    }

    #[Test]
    public function adjustmentsOfANewImageVariantDoNotUpdateIt()
    {
        $imageVariant = $this->imageVariantWithNewAdjustment();
        $this->mockPersistenceManager->method('isNewObject')->with($imageVariant)->willReturn(true);

        $this->mockPersistenceManager->expects(self::never())->method('update');

        $this->applyTypeSpecificHandling($imageVariant);
    }

    private function imageVariantWithNewAdjustment(): ImageVariant&MockObject
    {
        $mockPropertyMapper = $this->createMock(PropertyMapper::class);
        $mockPropertyMapper->method('convert')->willReturn(new CropImageAdjustment());
        $this->inject($this->converter, 'propertyMapper', $mockPropertyMapper);

        $imageVariant = $this->createMock(ImageVariant::class);
        $imageVariant->expects(self::once())->method('addAdjustments');

        return $imageVariant;
    }

    private function applyTypeSpecificHandling(ImageVariant $imageVariant): void
    {
        $source = ['adjustments' => [CropImageAdjustment::class => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10]]];
        $method = new \ReflectionMethod($this->converter, 'applyTypeSpecificHandling');
        $method->invoke($this->converter, $imageVariant, $source, [], new PropertyMappingConfiguration());
    }
}
