<?php
namespace Neos\Media\Tests\Unit\Domain\Service;

/*
 * This file is part of the Neos.Media package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\ResourceManagement\PersistentResource;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Media\Domain\Model\Image;
use Neos\Media\Domain\Model\Thumbnail;
use Neos\Media\Domain\Model\ThumbnailConfiguration;
use Neos\Media\Domain\Repository\ThumbnailRepository;
use Neos\Media\Domain\Service\ThumbnailService;

/**
 * Test case for the Thumbnail Service
 */
class ThumbnailServiceTest extends UnitTestCase
{
    /**
     * @var ThumbnailService
     */
    protected $thumbnailService;

    /**
     * @var ThumbnailRepository|MockObject
     */
    protected $mockThumbnailRepository;

    /**
     * An image of 800 x 600 pixels
     *
     * @var Image|MockObject
     */
    protected $mockImage;

    protected function setUp(): void
    {
        $this->mockImage = $this->createMock(Image::class);
        $this->mockImage->method('getWidth')->willReturn(800);
        $this->mockImage->method('getHeight')->willReturn(600);
        $this->mockImage->method('getMediaType')->willReturn('image/png');

        $mockPersistenceManager = $this->createMock(PersistenceManagerInterface::class);
        $mockPersistenceManager->method('getIdentifierByObject')->willReturn('image-identifier');

        $this->mockThumbnailRepository = $this->createMock(ThumbnailRepository::class);

        $this->thumbnailService = new ThumbnailService();
        $this->inject($this->thumbnailService, 'persistenceManager', $mockPersistenceManager);
        $this->inject($this->thumbnailService, 'thumbnailRepository', $this->mockThumbnailRepository);
        $this->inject($this->thumbnailService, 'formatConversions', []);
    }

    /**
     * @return array
     */
    public static function configurationsThatDoNotChangeTheImageProvider(): array
    {
        return [
            'no size at all' => [new ThumbnailConfiguration()],
            'only a maximum width above the image width' => [new ThumbnailConfiguration(null, 1600)],
            'only a maximum height equal to the image height' => [new ThumbnailConfiguration(null, null, null, 600)],
            'both maximums equal to the image size' => [new ThumbnailConfiguration(null, 800, null, 600)],
            'both maximums above the image size' => [new ThumbnailConfiguration(null, 1600, null, 1200)],
        ];
    }

    #[DataProvider('configurationsThatDoNotChangeTheImageProvider')]
    #[Test]
    public function getThumbnailReturnsTheImageItselfIfTheConfigurationDoesNotChangeIt(ThumbnailConfiguration $configuration): void
    {
        $this->storeThumbnailFor($configuration);

        $result = $this->thumbnailService->getThumbnail($this->mockImage, $configuration);

        self::assertSame($this->mockImage, $result);
    }

    /**
     * @return array
     */
    public static function configurationsThatChangeTheImageProvider(): array
    {
        return [
            'width' => [new ThumbnailConfiguration(400)],
            'height' => [new ThumbnailConfiguration(null, null, 300)],
            'width and a maximum height above the image height' => [new ThumbnailConfiguration(400, null, null, 1200)],
            'height and a maximum width above the image width' => [new ThumbnailConfiguration(null, 1600, 300)],
            'maximum width below the image width' => [new ThumbnailConfiguration(null, 400)],
            'maximum height below the image height' => [new ThumbnailConfiguration(null, null, null, 300)],
            'upscaling' => [new ThumbnailConfiguration(null, null, null, null, false, true)],
            'quality' => [new ThumbnailConfiguration(null, null, null, null, false, false, false, 80)],
            'format' => [new ThumbnailConfiguration(null, null, null, null, false, false, false, null, 'webp')],
        ];
    }

    #[DataProvider('configurationsThatChangeTheImageProvider')]
    #[Test]
    public function getThumbnailReturnsAThumbnailIfTheConfigurationChangesTheImage(ThumbnailConfiguration $configuration): void
    {
        $storedThumbnail = $this->storeThumbnailFor($configuration);

        $result = $this->thumbnailService->getThumbnail($this->mockImage, $configuration);

        self::assertSame($storedThumbnail, $result);
    }

    #[Test]
    public function getThumbnailReturnsAThumbnailIfTheMediaTypeOfTheImageIsConvertedToAnotherFormat(): void
    {
        $this->inject($this->thumbnailService, 'formatConversions', ['image/png' => 'image/webp']);
        $storedThumbnail = $this->storeThumbnailFor(new ThumbnailConfiguration(null, null, null, null, false, false, false, null, 'webp'));

        $result = $this->thumbnailService->getThumbnail($this->mockImage, new ThumbnailConfiguration());

        self::assertSame($storedThumbnail, $result);
    }

    /**
     * Lets the repository hold a generated thumbnail of the image for the given configuration
     */
    protected function storeThumbnailFor(ThumbnailConfiguration $configuration): Thumbnail
    {
        $mockThumbnail = $this->createMock(Thumbnail::class);
        $mockThumbnail->method('getConfigurationHash')->willReturn($configuration->getHash());
        $mockThumbnail->method('getResource')->willReturn($this->createMock(PersistentResource::class));
        $this->mockThumbnailRepository->method('__call')->with('findByOriginalAsset', [$this->mockImage])->willReturn([$mockThumbnail]);

        return $mockThumbnail;
    }
}
