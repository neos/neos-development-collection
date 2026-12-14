<?php

declare(strict_types=1);

namespace Neos\ContentRepositoryRegistry\Migration\Configuration;

use Neos\ContentRepository\NodeMigration\Command\MigrationConfiguration;
use Neos\ContentRepository\NodeMigration\MigrationException;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Package\PackageInterface;
use Neos\Flow\Package\PackageManager;
use Neos\Utility\Files as Files;

class PhpConfiguration extends Configuration
{
    #[Flow\Inject]
    protected PackageManager $packageManager;

    #[Flow\Inject]
    protected YamlConfiguration $yamlConfiguration;

    protected function loadConfiguration(string $version): MigrationConfiguration
    {
        if (!$this->isVersionAvailable($version)) {
            throw new MigrationException('The requested PhpConfiguration was not available.', 1796901380);
        }

        assert(is_array($this->availableVersions));
        $filePathAndName = $this->availableVersions[$version]['filePathAndName'];
        if (str_ends_with($filePathAndName, '.php')) {
            return $this->load(substr($filePathAndName, 0, -4));
        }

        return $this->yamlConfiguration->getMigrationVersion($version);
    }

    protected function registerAvailableVersions()
    {
        $this->availableVersions = [];
        foreach ($this->packageManager->getAvailablePackages() as $package) {
            $this->registerVersionInDirectory($package, 'ContentRepository');
        }

        $availableVersions = $this->availableVersions ?? [];
        // Existing YAML migrations keep working next to the PHP ones.
        foreach ($this->yamlConfiguration->getAvailableVersions() as $versionNumber => $versionInfo) {
            if (array_key_exists($versionNumber, $availableVersions)) {
                throw new MigrationException('The migration version ' . $versionNumber . ' exists as PHP and as YAML file, that is not supported.', 1796901455);
            }
            $availableVersions[$versionNumber] = $versionInfo;
        }
        ksort($availableVersions);
        $this->availableVersions = $availableVersions;
    }

    protected function registerVersionInDirectory(PackageInterface $package, string $directoryName): void
    {
        $possibleMigrationsPath = Files::concatenatePaths([$package->getPackagePath(), 'Migrations', $directoryName]);
        if (!is_dir($possibleMigrationsPath)) {
            return;
        }
        $directoryIterator = new \DirectoryIterator($possibleMigrationsPath);
        foreach ($directoryIterator as $fileInfo) {
            $fileName = $fileInfo->getFilename();
            if ($fileInfo->isFile() && !$fileInfo->isDot() && (substr($fileName, -4) === '.php')) {
                if (preg_match('/^Version[0-9]{14}.php$/', $fileName) !== 1) {
                    throw new MigrationException('The migration file ' . $fileName . ' is named wrong, expected format is "VersionYYYYMMDDHHmmss.php".', 1796901403);
                }
                $versionNumber = substr(substr($fileName, 7), 0, -4);
                if (array_key_exists($versionNumber, $this->availableVersions ?? [])) {
                    throw new MigrationException('The migration version ' . $versionNumber . ' exists twice, that is not supported.', 1796901430);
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

    public function load(string $pathAndFileName): MigrationConfiguration
    {
        $file = $pathAndFileName . '.php';
        if (!file_exists($file)) {
            throw new \RuntimeException(sprintf('File %s cannot be found', $file));
        }

        $className = $this->resolveClassName($file);
        if (!class_exists($className, false)) {
            require_once $file;
        }
        if (!is_subclass_of($className, MigrationConfiguration::class)) {
            throw new \RuntimeException(sprintf('%s must extend %s', $className, MigrationConfiguration::class));
        }

        return $className::create();
    }

    private function resolveClassName(string $file): string
    {
        $code = file_get_contents($file);
        if ($code === false) {
            throw new \RuntimeException(sprintf('File %s cannot be read', $file), 1797249948);
        }
        $tokens = \PhpToken::tokenize($code);
        $namespace = '';
        foreach ($tokens as $i => $token) {
            if ($token->is(T_NAMESPACE)) {
                for ($j = $i + 1; isset($tokens[$j]) && !$tokens[$j]->is([';', '{']); $j++) {
                    if ($tokens[$j]->is([T_NAME_QUALIFIED, T_STRING])) {
                        $namespace = $tokens[$j]->text;
                    }
                }
            }
            if ($token->is(T_CLASS)) {
                // skip `Foo::class` and anonymous `new class`
                $prev = $tokens[$i - 1] ?? null;
                if ($prev && $prev->is([T_DOUBLE_COLON, T_NEW])) {
                    continue;
                }
                for ($j = $i + 1; isset($tokens[$j]); $j++) {
                    if ($tokens[$j]->is(T_STRING)) {
                        return ltrim($namespace . '\\' . $tokens[$j]->text, '\\');
                    }
                }
            }
        }
        throw new \RuntimeException(sprintf('No class found in %s', $file));
    }
}
