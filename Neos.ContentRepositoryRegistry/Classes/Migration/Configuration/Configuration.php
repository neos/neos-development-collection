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
use Neos\ContentRepository\NodeMigration\MigrationException;

/**
 * Abstract Migration Configuration as a base for different configuration sources.
 */
abstract class Configuration implements ConfigurationInterface
{
    /**
     * @var array<string, array{filePathAndName: string, package: \Neos\Flow\Package\PackageInterface, formattedVersionNumber: string}>|null
     */
    protected ?array $availableVersions = null;

    /**
     * @var array<string, MigrationConfiguration>
     */
    protected array $loadedVersions = [];

    /**
     * Returns an array with all available versions.
     *
     * @return array<string, array{filePathAndName: string, package: \Neos\Flow\Package\PackageInterface, formattedVersionNumber: string}>
     */
    public function getAvailableVersions()
    {
        if ($this->availableVersions === null) {
            $this->registerAvailableVersions();
            assert($this->availableVersions !== null);
        }
        return $this->availableVersions;
    }

    /**
     * If the given version is available, true is returned.
     */
    public function isVersionAvailable(string $version): bool
    {
        if ($this->availableVersions === null) {
            $this->registerAvailableVersions();
        }
        return isset($this->availableVersions[$version]);
    }

    /**
     * Returns the configuration of the given version, if available.
     * @throws MigrationException
     */
    public function getMigrationVersion(string $version): MigrationConfiguration
    {
        if ($this->isVersionAvailable($version)) {
            if ($this->isVersionLoaded($version)) {
                $configuration = $this->loadedVersions[$version];
            } else {
                $configuration = $this->loadConfiguration($version);
                $this->loadedVersions[$version] = $configuration;
            }
            return $configuration;
        }
        throw new MigrationException('Specified version is not available.', 1345821746);
    }

    /**
     * Check if the given version has been loaded already.
     */
    protected function isVersionLoaded(string $version): bool
    {
        return array_key_exists($version, $this->loadedVersions);
    }

    /**
     * Loads a specific version into an array.
     */
    abstract protected function loadConfiguration(string $version): MigrationConfiguration;

    /**
     * Loads a list of available versions into an array.
     *
     * @return void
     */
    abstract protected function registerAvailableVersions();
}
