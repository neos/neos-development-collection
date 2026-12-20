<?php

declare(strict_types=1);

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

use Neos\Flow\Tests\UnitTestCase;
use Neos\Media\Domain\Service\ImageService;

/**
 * Test case for the PNG compression level used by the ImageService
 */
class ImageServicePngCompressionLevelTest extends UnitTestCase
{
    /**
     * @param array<string, mixed> $defaultOptions
     * @param array<string, mixed> $additionalOptions
     * @return array<string, mixed>
     */
    private function getOptions(array $defaultOptions, array $additionalOptions = []): array
    {
        $imageService = $this->getAccessibleMock(ImageService::class, []);
        $imageService->injectSettings(['image' => ['defaultOptions' => $defaultOptions]]);
        return $imageService->_call('getOptionsMergedWithDefaults', $additionalOptions);
    }

    public static function qualitiesAndLevels(): array
    {
        return [
            'quality 100' => [100, 0],
            'default quality' => [90, 0],
            'quality 80' => [80, 1],
            'quality 50' => [50, 4],
            'quality 0' => [0, 9],
        ];
    }

    /**
     * @test
     * @dataProvider qualitiesAndLevels
     */
    public function levelIsDerivedFromQualityIfNotConfigured(int $quality, int $expectedLevel): void
    {
        self::assertEquals($expectedLevel, $this->getOptions(['quality' => $quality])['png_compression_level']);
        self::assertEquals($expectedLevel, $this->getOptions(['quality' => $quality, 'png_compression_level' => null])['png_compression_level']);
        self::assertEquals($expectedLevel, $this->getOptions(['quality' => 70], ['quality' => $quality])['png_compression_level']);
    }

    /**
     * @test
     */
    public function configuredLevelIsUsedWhateverTheQuality(): void
    {
        foreach ([0, 6, 9] as $level) {
            $options = $this->getOptions(['quality' => 90, 'png_compression_level' => $level], ['quality' => 50]);
            self::assertSame($level, $options['png_compression_level']);
            self::assertSame(50, $options['jpeg_quality']);
        }
    }
}
