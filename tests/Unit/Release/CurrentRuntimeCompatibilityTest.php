<?php

namespace Toggly\FeatureManagement\Tests\Unit\Release;

use PHPUnit\Framework\TestCase;
use Toggly\FeatureManagement\SdkIdentity;

/**
 * Contract checks for the current PHP framework support matrix.
 */
class CurrentRuntimeCompatibilityTest extends TestCase
{
    public function testPackageConstraintsRetainExistingPhpLinesAndIncludePhp85(): void
    {
        foreach (['composer.json', 'packages/laravel/composer.json', 'packages/wordpress/composer.json'] as $manifest) {
            $json = $this->readJson($manifest);

            $this->assertSame(
                '^7.4|^8.0|^8.1|^8.2|^8.3|^8.4|^8.5',
                $json['require']['php'],
                $manifest
            );
        }
    }

    public function testLaravelPackageDocumentsCurrentHostMajorsOnly(): void
    {
        $json = $this->readJson('packages/laravel/composer.json');

        $this->assertSame(
            'Laravel support package (^12.0|^13.0)',
            $json['suggest']['illuminate/support']
        );
        $this->assertSame(
            'Laravel HTTP integration (^12.0|^13.0)',
            $json['suggest']['illuminate/http']
        );
        $this->assertSame(
            'Laravel cache storage provider (^12.0|^13.0)',
            $json['suggest']['illuminate/cache']
        );
    }

    public function testCiExercisesPhpFloorThroughLatestAndCurrentLaravelHostsFromPackedArtifacts(): void
    {
        $workflow = (string) file_get_contents($this->repoRoot() . '/.github/workflows/ci.yml');
        $releaseWorkflow = (string) file_get_contents($this->repoRoot() . '/.github/workflows/release.yml');

        $this->assertStringContainsString("php-version: ['7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5']", $workflow);
        $this->assertStringContainsString("'8.5'", $workflow);
        $this->assertStringContainsString("laravel-version: '12.74.0'", $workflow);
        $this->assertStringContainsString("laravel-version: '13.44.1'", $workflow);
        $this->assertStringContainsString('"laravel/framework:${framework_version}"', $workflow);
        $this->assertStringNotContainsString("laravel-version: '10.3.3'", $workflow);
        $this->assertStringNotContainsString("laravel-version: '11.6.1'", $workflow);
        $this->assertStringContainsString('composer archive --format=tar', $workflow);
        $this->assertStringContainsString('composer archive --format=zip', $workflow);
        $this->assertStringContainsString('repositories.toggly artifact', $workflow);
        $this->assertStringContainsString(
            'sonar.coverage.exclusions=**/Telemetry/Pb/**,**/GPBMetadata/**,packages/wordpress/toggly.php',
            $workflow
        );
        $this->assertStringContainsString('laravel-bootstrap.php', $workflow);
        $this->assertStringContainsString("'8.5'", $releaseWorkflow);
    }

    public function testCoreDevConstraintsIncludeCurrentPhpunitIlluminateAndProtobufMajors(): void
    {
        $json = $this->readJson('composer.json');

        $this->assertSame('^9.6|^10|^11|^12|^13', $json['require-dev']['phpunit/phpunit']);
        $this->assertSame('^12.0|^13.0', $json['require-dev']['illuminate/cache']);
        $this->assertSame('^12.0|^13.0', $json['require-dev']['illuminate/contracts']);
        $this->assertSame('^12.0|^13.0', $json['require-dev']['illuminate/http']);
        $this->assertSame('^12.0|^13.0', $json['require-dev']['illuminate/routing']);
        $this->assertSame('^3.25|^4.0|^5.0', $json['require-dev']['google/protobuf']);
        $this->assertStringContainsString('^5.0', $json['suggest']['google/protobuf']);
    }

    public function testLaravelHostJobsDoNotIgnoreSecurityAdvisoriesAndWordPressWaitsForMysql(): void
    {
        $workflow = (string) file_get_contents($this->repoRoot() . '/.github/workflows/ci.yml');
        $policyFixture = (string) file_get_contents($this->repoRoot() . '/tests/HostFixtures/configure-laravel-policy.php');
        $bootstrapFixture = (string) file_get_contents($this->repoRoot() . '/tests/HostFixtures/laravel-bootstrap.php');

        $this->assertStringContainsString('create-project --no-install --no-scripts', $workflow);
        $this->assertStringContainsString('configure-laravel-policy.php', $workflow);
        $this->assertStringContainsString('PKSA-b41t-wbzk-9q51', $policyFixture);
        $this->assertStringNotContainsString('ignore-id', $policyFixture);
        $this->assertStringNotContainsString("'10.3.3' =>", $policyFixture);
        $this->assertStringNotContainsString("'11.6.1' =>", $policyFixture);
        $this->assertStringNotContainsString('--no-blocking', $workflow);
        $this->assertStringNotContainsString('--no-security-blocking', $workflow);
        $this->assertStringNotContainsString('advisories.block', $workflow);

        $this->assertStringContainsString('MockHandler', $bootstrapFixture);
        $this->assertStringContainsString('laravel-definitions.json', $bootstrapFixture);
        $this->assertStringContainsString('Toggly::isEnabled', $bootstrapFixture);
        $this->assertStringContainsString('FeatureGateMiddleware', $bootstrapFixture);
        $this->assertStringContainsString('@feature', $bootstrapFixture);
        $this->assertStringContainsString('<x-feature', $bootstrapFixture);
        $this->assertStringContainsString('parity-targeting-groups', $bootstrapFixture);
        $this->assertStringContainsString('parity-user-claims-match', $bootstrapFixture);
        $this->assertStringContainsString('parity-browser-family-match', $bootstrapFixture);
        $this->assertStringContainsString('parity-percentage-zero', $bootstrapFixture);
        $this->assertStringContainsString('parity-unknown-filter', $bootstrapFixture);
        $this->assertStringContainsString('refreshFeatures', $bootstrapFixture);

        $laravelDefinitions = (string) file_get_contents(
            $this->repoRoot() . '/tests/HostFixtures/laravel-definitions.json'
        );
        $this->assertStringContainsString('"featureKey": "enabled-flag"', $laravelDefinitions);
        $this->assertStringContainsString('"featureKey": "parity-targeting-groups"', $laravelDefinitions);
        $this->assertStringContainsString('"name": "BrowserFamily"', $laravelDefinitions);

        $mysqlReady = strpos($workflow, '@mysqli_connect("127.0.0.1", "root", "root", "wordpress")');
        $wordpressInstall = strpos($workflow, 'wp core install --path="$wordpress"');
        $this->assertNotFalse($mysqlReady);
        $this->assertNotFalse($wordpressInstall);
        $this->assertLessThan($wordpressInstall, $mysqlReady);

        $wordpressJob = strstr($workflow, '  wordpress-hosts:');
        $this->assertNotFalse($wordpressJob);
        $this->assertStringContainsString("wordpress-version: '5.0'", $wordpressJob);
        $this->assertStringContainsString("php-version: '7.4'", $wordpressJob);
        $this->assertStringContainsString("wordpress-version: '7.1.5'", $wordpressJob);
        $this->assertStringContainsString("php-version: '8.5'", $wordpressJob);
        $this->assertStringContainsString('wordpress-mock-definitions-server.php', $wordpressJob);
        $this->assertStringContainsString('wordpress-flag-evaluation.php', $wordpressJob);
        $this->assertStringContainsString("MYSQL_ROOT_HOST: '%'", $wordpressJob);
        $this->assertStringNotContainsString('MYSQL_ALLOW_EMPTY_PASSWORD', $wordpressJob);
        $this->assertStringNotContainsString('MYSQL_USER:', $wordpressJob);
        $this->assertStringNotContainsString('  wordpress-host:', $workflow);

        $wordpressService = strstr($wordpressJob, '      mysql:');
        $this->assertNotFalse($wordpressService);
        $wordpressService = strstr($wordpressService, "\n\n    steps:", true);
        $this->assertNotFalse($wordpressService);
        $this->assertStringContainsString("ports:\n          - 3306:3306", $wordpressService);
    }

    public function testWordpressPluginHeaderDeclaresProvenSupportFloors(): void
    {
        $pluginHeader = (string) file_get_contents($this->repoRoot() . '/packages/wordpress/toggly.php');

        $this->assertStringContainsString('* Requires at least: 5.0', $pluginHeader);
        $this->assertStringContainsString('* Tested up to: 7.1', $pluginHeader);
        $this->assertStringContainsString('* Requires PHP: 7.4', $pluginHeader);
    }

    public function testConfigureLaravelPolicyIsANoOpForSupportedHosts(): void
    {
        foreach (['12.74.0', '13.44.1'] as $laravelVersion) {
            $hostDirectory = sys_get_temp_dir() . '/toggly-laravel-policy-' . bin2hex(random_bytes(8));
            mkdir($hostDirectory);
            $manifestPath = $hostDirectory . '/composer.json';
            file_put_contents($manifestPath, "{}\n");

            try {
                $command = sprintf(
                    '%s %s %s %s',
                    escapeshellarg(PHP_BINARY),
                    escapeshellarg($this->repoRoot() . '/tests/HostFixtures/configure-laravel-policy.php'),
                    escapeshellarg($hostDirectory),
                    escapeshellarg($laravelVersion)
                );
                exec($command, $output, $exitCode);

                $this->assertSame(0, $exitCode, implode("\n", $output));

                $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
                $this->assertSame([], $manifest);
                $this->assertArrayNotHasKey('config', $manifest);
            } finally {
                unlink($manifestPath);
                rmdir($hostDirectory);
            }
        }
    }

    public function testCorePackageRuntimeIdentityMatchesTheManifestRelease(): void
    {
        $json = $this->readJson('composer.json');

        $this->assertSame('1.3.2', $json['version']);
        $this->assertSame('toggly-php/1.3.2', SdkIdentity::userAgent());
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $relativePath): array
    {
        $content = file_get_contents($this->repoRoot() . '/' . $relativePath);
        $this->assertNotFalse($content);

        $json = json_decode($content, true);
        $this->assertIsArray($json);

        return $json;
    }
}
