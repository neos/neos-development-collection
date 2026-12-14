<?php

declare(strict_types=1);

namespace Neos\ContentRepositoryRegistry\Migration\Configuration;

/*
 * This file is part of the Neos.ContentRepository package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Neos\ContentRepository\NodeMigration\Command\MigrationConfiguration;
use Neos\ContentRepository\NodeMigration\Command\NodeMigration;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationFilter;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationFilters;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationTransformation;
use Neos\ContentRepository\NodeMigration\Command\NodeMigrationTransformations;
use Neos\ContentRepository\NodeMigration\MigrationException;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Configuration\Source\YamlSource;
use Neos\Flow\Package\PackageInterface;
use Neos\Flow\Package\PackageManager;
use Neos\Utility\Files as Files;

/**
 * Migration Configuration using YAML files.
 */
class YamlConfiguration extends Configuration
{
    /**
     * @Flow\Inject
     * @var YamlSource
     */
    protected $yamlSourceImporter;

    /**
     * @Flow\Inject
     * @var PackageManager
     */
    protected $packageManager;

    /**
     * Loads a list of available versions into an array.
     *
     * @return void
     * @throws MigrationException
     */
    protected function registerAvailableVersions()
    {
        $this->availableVersions = [];
        foreach ($this->packageManager->getAvailablePackages() as $package) {
            $this->registerVersionInDirectory($package, 'ContentRepository');
        }
        assert(is_array($this->availableVersions));
        ksort($this->availableVersions);
    }

    /**
     * @param PackageInterface $package
     * @param string $directoryName
     * @return void
     * @throws MigrationException
     */
    protected function registerVersionInDirectory(PackageInterface $package, string $directoryName)
    {
        assert(is_array($this->availableVersions));
        $possibleMigrationsPath = Files::concatenatePaths([$package->getPackagePath(), 'Migrations', $directoryName]);
        if (!is_dir($possibleMigrationsPath)) {
            return;
        }
        $directoryIterator = new \DirectoryIterator($possibleMigrationsPath);
        foreach ($directoryIterator as $fileInfo) {
            $filename = $fileInfo->getFilename();
            if ($fileInfo->isFile() && $filename[0] !== '.' && (substr($filename, -5) === '.yaml')) {
                if (preg_match('/^Version[0-9]{14}.yaml$/', $filename) !== 1) {
                    throw new MigrationException('The migration file ' . $filename . ' is named wrong, expected format is "VersionYYYYMMDDHHmmss.yaml".', 1515752616);
                }
                $versionNumber = substr(substr($filename, 7), 0, -5);
                if (array_key_exists($versionNumber, $this->availableVersions)) {
                    throw new MigrationException('The migration version ' . $versionNumber . ' exists twice, that is not supported.', 1345823182);
                }
                $versionFile = Files::getUnixStylePath($fileInfo->getPathname());
                $this->availableVersions[$versionNumber] = [
                    'filePathAndName' => $versionFile,
                    'package' => $package,
                    'formattedVersionNumber' =>
                            // DD-MM-YYYY HH:MM:SS
                        $versionNumber[6] . $versionNumber[7] . '-' .
                        $versionNumber[4] . $versionNumber[5] . '-' .
                        $versionNumber[0] . $versionNumber[1] . $versionNumber[2] . $versionNumber[3] . ' ' .
                        $versionNumber[8] . $versionNumber[9] . ':' . $versionNumber[10] . $versionNumber[11] . ':' . $versionNumber[12] . $versionNumber[13]
                ];
            }
        }
    }

    /**
     * @throws MigrationException
     */
    protected function loadConfiguration(string $version): MigrationConfiguration
    {
        if (!$this->isVersionAvailable($version)) {
            throw new MigrationException('The requested YamlConfiguration was not available.', 1345822283);
        }

        assert(is_array($this->availableVersions));
        $configuration = $this->yamlSourceImporter->load(substr($this->availableVersions[$version]['filePathAndName'], 0, -5));

        $migrations = array_map(
            fn (array $migration) => new NodeMigration(
                NodeMigrationFilters::create(...array_map(
                    fn (array $filter) => new NodeMigrationFilter($filter['type'], $filter['settings'] ?? []),
                    $migration['filters'] ?? []
                )),
                NodeMigrationTransformations::create(...array_map(
                    fn (array $transformation) => new NodeMigrationTransformation($transformation['type'], $transformation['settings'] ?? []),
                    $migration['transformations'] ?? []
                )),
            ),
            $configuration['migration'] ?? []
        );

        // A YAML migration has no class of its own, so create() cannot rebuild it.
        return new class ($configuration['comments'] ?? null, $configuration['warnings'] ?? null, ...$migrations) extends MigrationConfiguration {
            public static function create(): static
            {
                throw new \BadMethodCallException('A YAML migration is loaded through YamlConfiguration.', 1765708800);
            }
        };
    }
}
