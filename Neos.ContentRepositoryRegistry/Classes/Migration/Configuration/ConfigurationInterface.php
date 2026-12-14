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

/**
 * Interface for Migration Configurations to allow different configuration sources.
 */
interface ConfigurationInterface
{
    /**
     * Returns all available versions.
     *
     * @return array<string, array{filePathAndName: string, package: \Neos\Flow\Package\PackageInterface, formattedVersionNumber: string}>
     */
    public function getAvailableVersions();

    /**
     * Is the given version available?
     */
    public function isVersionAvailable(string $version): bool;

    /**
     * Returns the migration configuration with the given version.
     */
    public function getMigrationVersion(string $version): MigrationConfiguration;
}
