<?php
declare(strict_types=1);

namespace Neos\Media\Tests\Functional\Domain\Service;

/*
 * This file is part of the Neos.Media package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Imagine\Image\ImageInterface;
use Neos\Flow\Configuration\ConfigurationManager;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Media\Domain\Model\Adjustment\QualityImageAdjustment;
use Neos\Media\Domain\Model\Adjustment\ResizeImageAdjustment;
use Neos\Media\Domain\Service\ImageService;

/**
 * Functional test case for the format specific options of the ImageService
 */
class ImageServiceFormatOptionsTest extends FunctionalTestCase
{
    /**
     * @var boolean
     */
    protected static $testablePersistenceEnabled = true;

    private ImageService $imageService;

    /**
     * @var array<string, mixed>
     */
    private array $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->imageService = $this->objectManager->get(ImageService::class);
        $this->settings = $this->objectManager->get(ConfigurationManager::class)->getConfiguration(ConfigurationManager::CONFIGURATION_TYPE_SETTINGS, 'Neos.Media');
    }

    protected function tearDown(): void
    {
        $this->imageService->injectSettings($this->settings);
        parent::tearDown();
    }

    /**
     * @param array<string, string> $interlaceByFormat
     */
    private function configureInterlacing(string $default, array $interlaceByFormat): void
    {
        $settings = $this->settings;
        $settings['image']['defaultOptions']['interlace'] = $default;
        $settings['image']['formatOptions'] = array_map(static fn (string $interlace) => ['interlace' => $interlace], $interlaceByFormat);
        $this->imageService->injectSettings($settings);
    }

    private function isGeneratedImageInterlaced(string $sourceFormat, ?string $targetFormat = null): bool
    {
        $image = imagecreatetruecolor(200, 200);
        imagefilledellipse($image, 100, 100, 150, 150, imagecolorallocate($image, 0, 173, 238));
        // The upload is interlaced, which must not have an effect on the generated image
        imageinterlace($image, true);
        ob_start();
        $sourceFormat === 'png' ? imagepng($image) : imagejpeg($image);
        $resource = $this->objectManager->get(ResourceManager::class)->importResourceFromContent(ob_get_clean(), 'image.' . $sourceFormat);

        $result = $this->imageService->processImage($resource, [new ResizeImageAdjustment(['maximumWidth' => 100])], $targetFormat);
        $content = stream_get_contents($result['resource']->getStream());
        if (strpos($content, "\x89PNG") === 0) {
            // interlace method in the IHDR chunk
            return ord($content[28]) === 1;
        }
        // progressive JPEGs start their frame with an SOF2 marker
        return strpos($content, "\xFF\xC2") !== false;
    }

    /**
     * @test
     */
    public function defaultOptionAppliesToAllFormatsWithoutFormatOptions(): void
    {
        $this->configureInterlacing(ImageInterface::INTERLACE_PLANE, []);
        self::assertTrue($this->isGeneratedImageInterlaced('jpg'));
        self::assertTrue($this->isGeneratedImageInterlaced('png'));
    }

    /**
     * @test
     */
    public function formatOptionEnablesInterlacingForJpgAndJpegOnly(): void
    {
        $this->configureInterlacing(ImageInterface::INTERLACE_NONE, ['jpg' => ImageInterface::INTERLACE_PLANE]);
        self::assertTrue($this->isGeneratedImageInterlaced('jpg'));
        self::assertTrue($this->isGeneratedImageInterlaced('jpeg'));
        self::assertFalse($this->isGeneratedImageInterlaced('png'));
    }

    /**
     * @test
     */
    public function formatOptionDisablesInterlacingEnabledByDefault(): void
    {
        $this->configureInterlacing(ImageInterface::INTERLACE_PLANE, ['png' => ImageInterface::INTERLACE_NONE]);
        self::assertTrue($this->isGeneratedImageInterlaced('jpg'));
        self::assertFalse($this->isGeneratedImageInterlaced('png'));
    }

    /**
     * @test
     */
    public function formatOfTheGeneratedImageIsDecisive(): void
    {
        $this->configureInterlacing(ImageInterface::INTERLACE_NONE, ['jpg' => ImageInterface::INTERLACE_PLANE]);
        self::assertTrue($this->isGeneratedImageInterlaced('png', 'jpg'));
        self::assertFalse($this->isGeneratedImageInterlaced('jpg', 'png'));
    }

    /**
     * @param array<int, object> $additionalAdjustments
     * @return array{quality: int, size: int}
     */
    private function generateImageWithNoise(string $sourceFormat, array $additionalAdjustments = []): array
    {
        $image = imagecreatetruecolor(200, 200);
        mt_srand(1);
        for ($x = 0; $x < 200; $x++) {
            for ($y = 0; $y < 200; $y++) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        ob_start();
        $sourceFormat === 'png' ? imagepng($image) : imagejpeg($image, null, 100);
        $resource = $this->objectManager->get(ResourceManager::class)->importResourceFromContent(ob_get_clean(), 'image.' . $sourceFormat);
        $result = $this->imageService->processImage($resource, array_merge([new ResizeImageAdjustment(['maximumWidth' => 100])], $additionalAdjustments));
        return ['quality' => $result['quality'], 'size' => strlen(stream_get_contents($result['resource']->getStream()))];
    }

    private function configureQuality(int $default, ?int $jpgQuality): void
    {
        $settings = $this->settings;
        $settings['image']['defaultOptions']['quality'] = $default;
        $settings['image']['formatOptions'] = $jpgQuality === null ? [] : ['jpg' => ['quality' => $jpgQuality]];
        $this->imageService->injectSettings($settings);
    }

    /**
     * @test
     */
    public function qualityCanBeSetPerFormat(): void
    {
        $this->configureQuality(90, null);
        $defaultJpg = $this->generateImageWithNoise('jpg');
        self::assertSame(90, $defaultJpg['quality']);

        $this->configureQuality(90, 20);
        $jpg = $this->generateImageWithNoise('jpg');
        self::assertSame(20, $jpg['quality']);
        self::assertLessThan($defaultJpg['size'], $jpg['size']);
        self::assertSame(20, $this->generateImageWithNoise('jpeg')['quality']);
        self::assertSame(90, $this->generateImageWithNoise('png')['quality']);
    }

    /**
     * @test
     */
    public function qualityAdjustmentTakesPrecedenceOverFormatOptions(): void
    {
        $this->configureQuality(90, 20);
        $result = $this->generateImageWithNoise('jpg', [new QualityImageAdjustment(['quality' => 60])]);
        self::assertSame(60, $result['quality']);
    }
}
