<?php

declare(strict_types=1);

use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationIntegrityValidator;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageDiscovery;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageLoader;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackageDiscovery;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackageLoader;
use Rombt\ThemeCore\Provisioning\Execution\Infrastructure\FileProvisioningIdentityMap;
use Rombt\ThemeCore\Provisioning\Execution\PreparedProvisioning;
use Rombt\ThemeCore\Provisioning\Execution\ProvisioningExecutionService;
use Rombt\ThemeCore\Provisioning\Execution\ProvisioningPackagePreparer;
use Rombt\ThemeCore\Provisioning\Execution\Platform\WordPress\WordPressProvisioningPageExecutor;

require dirname(__DIR__) . '/vendor/autoload.php';

$options = getopt('', [
    'wp-load:',
    'content-packages:',
    'content-package:',
    'provisioning-packages:',
    'provisioning-package:',
    'state:',
]);

$required = static function (array $options, string $key): string {
    $value = $options[$key] ?? null;
    if (!is_string($value) || trim($value) === '') {
        throw new InvalidArgumentException(sprintf('Required CLI option "--%s" is missing.', $key));
    }

    return $value;
};

try {
    $wpLoad = realpath($required($options, 'wp-load'));
    if ($wpLoad === false || !is_file($wpLoad)) {
        throw new RuntimeException('The supplied --wp-load path must point to an existing WordPress wp-load.php file.');
    }
    require_once $wpLoad;

    $contentDiscovery = new ContentConfigurationPackageDiscovery();
    $provisioningDiscovery = new ProvisioningConfigurationPackageDiscovery();

    $findPackage = static function (iterable $packages, string $id, string $kind): object {
        foreach ($packages as $package) {
            if ($package->id()->value() === $id) {
                return $package;
            }
        }

        throw new RuntimeException(sprintf('%s package "%s" was not found.', $kind, $id));
    };

    $discoveredContent = $findPackage(
        $contentDiscovery->discover($required($options, 'content-packages')),
        $required($options, 'content-package'),
        'Content Configuration',
    );
    $discoveredProvisioning = $findPackage(
        $provisioningDiscovery->discover($required($options, 'provisioning-packages')),
        $required($options, 'provisioning-package'),
        'Provisioning Configuration',
    );

    $contentLoader = new ContentConfigurationPackageLoader(
        (new ContentConfigurationDomainRegistryFactory())->create(),
        new ContentConfigurationIntegrityValidator(),
    );
    $provisioningLoader = new ProvisioningConfigurationPackageLoader(
        (new ProvisioningConfigurationDomainRegistryFactory())->create(),
    );

    $prepared = (new ProvisioningPackagePreparer($contentLoader, $provisioningLoader))
        ->prepare($discoveredContent, $discoveredProvisioning);

    if (!$prepared instanceof PreparedProvisioning) {
        throw new RuntimeException('Provisioning preparation returned an invalid result.');
    }

    $report = (new ProvisioningExecutionService())->execute(
        $prepared,
        new WordPressProvisioningPageExecutor(),
        new FileProvisioningIdentityMap($required($options, 'state')),
    );

    fwrite(STDOUT, json_encode([
        'status' => $report->status(),
        'succeeded' => $report->succeeded(),
        'failed' => $report->failed(),
        'results' => $report->results(),
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);

    exit($report->failed() === 0 ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Provisioning failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
