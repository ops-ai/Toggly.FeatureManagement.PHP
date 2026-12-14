<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Toggly\FeatureManagement\Config\TogglySettings;
use Toggly\FeatureManagement\Contracts\FeatureSnapshotProviderInterface;
use Toggly\FeatureManagement\Core\FeatureManager;
use Toggly\FeatureManagement\Core\FeatureProvider;
use Toggly\FeatureManagement\Http\TogglyHttpClient;
use Toggly\Laravel\Facades\Toggly;
use Toggly\Laravel\Middleware\FeatureGateMiddleware;

if ($argc !== 2) {
    throw new InvalidArgumentException('Pass the Laravel application path.');
}

$applicationPath = $argv[1];
$autoload = $applicationPath . '/vendor/autoload.php';
$bootstrap = $applicationPath . '/bootstrap/app.php';

if (!is_file($autoload) || !is_file($bootstrap)) {
    throw new RuntimeException('Laravel host is missing its Composer autoloader or bootstrap file.');
}

require $autoload;

$app = require $bootstrap;
$app->make(Kernel::class)->bootstrap();

$definitionsPath = __DIR__ . '/laravel-definitions.json';
$definitionsPayload = file_get_contents($definitionsPath);
if ($definitionsPayload === false) {
    throw new RuntimeException('Missing laravel-definitions.json host fixture.');
}
// Validate JSON once so host CI fails loudly on a corrupt payload.
json_decode($definitionsPayload, true, 512, JSON_THROW_ON_ERROR);

// Mock the Toggly definitions API with a realistic payload. Queue enough
// identical 200s for any incidental follow-up GETs during the fixture.
$mockHandler = new MockHandler([
    new Response(200, ['Content-Type' => 'application/json', 'ETag' => '"host-fixture-rev-1"'], $definitionsPayload),
    new Response(200, ['Content-Type' => 'application/json', 'ETag' => '"host-fixture-rev-1"'], $definitionsPayload),
    new Response(200, ['Content-Type' => 'application/json', 'ETag' => '"host-fixture-rev-1"'], $definitionsPayload),
]);

$mockedClient = new Client(['handler' => HandlerStack::create($mockHandler)]);
$requestFactory = new HttpFactory();

foreach ([
    ClientInterface::class,
    RequestFactoryInterface::class,
    TogglyHttpClient::class,
    FeatureProvider::class,
    FeatureManager::class,
    FeatureSnapshotProviderInterface::class,
    TogglySettings::class,
    'toggly',
] as $abstract) {
    $app->forgetInstance($abstract);
}

$app->instance(ClientInterface::class, $mockedClient);
$app->instance(RequestFactoryInterface::class, $requestFactory);

// Laravel 11+ skeletons default CACHE_STORE=database. Host fixtures do not
// migrate sqlite, so force an in-memory cache before Toggly resolves its
// snapshot provider.
config([
    'cache.default' => 'array',
    'toggly.app_key' => 'host-fixture-app-key',
    'toggly.environment' => 'Production',
    'toggly.base_url' => 'https://definitions.test/',
    'toggly.use_signed_definitions' => false,
    'toggly.enable_variants' => false,
    'toggly.enable_live_updates' => false,
    'toggly.snapshot_provider' => 'cache',
]);

$manager = $app->make(FeatureManager::class);
if (!$manager instanceof FeatureManager) {
    throw new RuntimeException('Laravel did not resolve the Toggly FeatureManager.');
}

$provider = $app->make(FeatureProvider::class);
$provider->refreshFeatures(true);

$facadeCases = [
    'enabled-flag' => true,
    'disabled-flag' => false,
    'empty-filters' => false,
    'missing-flag' => false,
    'checkout-layout' => true,
    'beta-banner' => false,
    'parity-percentage-zero' => false,
    'parity-unknown-filter' => false,
];

foreach ($facadeCases as $featureKey => $expected) {
    $actual = Toggly::isEnabled($featureKey);
    if ($actual !== $expected) {
        throw new RuntimeException(sprintf(
            'Facade evaluation failed for %s: expected %s, got %s.',
            $featureKey,
            $expected ? 'true' : 'false',
            $actual ? 'true' : 'false'
        ));
    }
}

$targetingOn = Toggly::isEnabled('targeting-beta', ['identity' => 'laravel-ci-user']);
$targetingOff = Toggly::isEnabled('targeting-beta', ['identity' => 'other-user']);
if ($targetingOn !== true) {
    throw new RuntimeException('Targeting filter should enable for laravel-ci-user.');
}
if ($targetingOff !== false) {
    throw new RuntimeException('Targeting filter should deny other-user when DefaultRolloutPercentage is 0.');
}

$groupsOn = Toggly::isEnabled('parity-targeting-groups', ['identity' => 'u', 'groups' => ['beta']]);
$groupsOff = Toggly::isEnabled('parity-targeting-groups', ['identity' => 'u', 'groups' => ['other']]);
if ($groupsOn !== true) {
    throw new RuntimeException('parity-targeting-groups should enable for group beta.');
}
if ($groupsOff !== false) {
    throw new RuntimeException('parity-targeting-groups should deny without group beta.');
}

$claimsOn = Toggly::isEnabled('parity-user-claims-match', ['identity' => 'u', 'claims' => ['role' => 'admin']]);
$claimsOff = Toggly::isEnabled('parity-user-claims-match', ['identity' => 'u', 'claims' => ['role' => 'user']]);
if ($claimsOn !== true) {
    throw new RuntimeException('parity-user-claims-match should enable for role=admin.');
}
if ($claimsOff !== false) {
    throw new RuntimeException('parity-user-claims-match should deny for role=user.');
}

$browserOn = Toggly::isEnabled('parity-browser-family-match', [
    'identity' => 'u',
    'request' => [
        'userAgent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
    ],
]);
if ($browserOn !== true) {
    throw new RuntimeException('parity-browser-family-match should enable for Chrome UA.');
}

$middleware = $app->make(FeatureGateMiddleware::class);
$passResponse = $middleware->handle(
    Request::create('/toggly-host-fixture/enabled', 'GET'),
    static fn () => response('feature-allowed', 200),
    'enabled-flag'
);
if ((string) $passResponse->getContent() !== 'feature-allowed' || $passResponse->getStatusCode() !== 200) {
    throw new RuntimeException('FeatureGateMiddleware failed to allow an enabled feature.');
}

$blocked = false;
try {
    $middleware->handle(
        Request::create('/toggly-host-fixture/disabled', 'GET'),
        static fn () => response('should-not-run', 200),
        'disabled-flag'
    );
} catch (Throwable $exception) {
    $blocked = method_exists($exception, 'getStatusCode')
        ? (int) $exception->getStatusCode() === 404
        : str_contains($exception->getMessage(), 'Feature not enabled');
}
if (!$blocked) {
    throw new RuntimeException('FeatureGateMiddleware failed to block a disabled feature.');
}

$bladeViewPath = $applicationPath . '/resources/views/toggly-host-fixture.blade.php';
file_put_contents($bladeViewPath, <<<'BLADE'
@feature('enabled-flag')
ENABLED_OK
@endfeature
@feature('disabled-flag')
DISABLED_LEAK
@endfeature
@unlessfeature('disabled-flag')
UNLESS_OK
@endunlessfeature
<x-feature name="enabled-flag">
COMPONENT_ON
</x-feature>
<x-feature name="disabled-flag">
COMPONENT_LEAK
</x-feature>
BLADE);

$bladeOutput = view('toggly-host-fixture')->render();
if (!str_contains($bladeOutput, 'ENABLED_OK')) {
    throw new RuntimeException('Blade @feature failed to render content for an enabled flag.');
}
if (str_contains($bladeOutput, 'DISABLED_LEAK')) {
    throw new RuntimeException('Blade @feature leaked content for a disabled flag.');
}
if (!str_contains($bladeOutput, 'UNLESS_OK')) {
    throw new RuntimeException('Blade @unlessfeature failed for a disabled flag.');
}
if (!str_contains($bladeOutput, 'COMPONENT_ON')) {
    throw new RuntimeException('Blade <x-feature> failed to render content for an enabled flag.');
}
if (str_contains($bladeOutput, 'COMPONENT_LEAK')) {
    throw new RuntimeException('Blade <x-feature> leaked content for a disabled flag.');
}

fwrite(STDOUT, "Toggly Laravel package discovery, FeatureManager init, and flag evaluation (facade/middleware/Blade + parity fixtures) passed.\n");
