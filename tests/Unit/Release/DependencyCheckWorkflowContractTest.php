<?php

namespace Toggly\FeatureManagement\Tests\Unit\Release;

use PHPUnit\Framework\TestCase;

/**
 * Guard the PHP SDK's OWASP / Composer advisory gate against false-green scans.
 */
class DependencyCheckWorkflowContractTest extends TestCase
{
    public function testOwaspScanFailsTheJobOnHighCvssFindings(): void
    {
        $job = $this->dependencyCheckJob();

        $this->assertStringContainsString('--failOnCVSS 7', $job);
        $this->assertStringContainsString('composer audit', $job);
        $this->assertStringContainsString('--suppression /src/dependency-check-suppressions.xml', $job);
        $this->assertStringContainsString('Require NVD API key for trusted OWASP analysis', $job);
        $this->assertStringNotContainsString('continue-on-error: true', $this->owaspScanStep($job));
        $this->assertStringContainsString('owasp/dependency-check:latest', $job);
        $this->assertStringNotContainsString('dependency-check/Dependency-Check_Action@', $job);
    }

    public function testWordpressPackageCpeFalsePositivesAreSuppressed(): void
    {
        $path = dirname(__DIR__, 3) . '/dependency-check-suppressions.xml';
        $this->assertFileExists($path);
        $xml = file_get_contents($path);
        $this->assertNotFalse($xml);
        $this->assertStringContainsString('pkg:composer/toggly/wordpress@', $xml);
        $this->assertStringContainsString('cpe:/a:wordpress:wordpress', $xml);
        $this->assertStringContainsString('False positive', $xml);
    }

    public function testForkedPullRequestsSkipCredentialedOwaspWithoutUsingPullRequestTarget(): void
    {
        $workflow = $this->workflow();
        $job = $this->dependencyCheckJob();

        $this->assertStringContainsString('github.event.pull_request.head.repo.fork', $job);
        $this->assertStringContainsString("steps.owasp-eligibility.outputs.scan == 'true'", $job);
        $this->assertStringContainsString(
            'OWASP Dependency-Check is skipped for forked pull requests',
            $job
        );
        $this->assertSame(0, preg_match('/^\s*pull_request_target\s*:/m', $workflow));
    }

    public function testSummaryFailsWhenDependencyCheckFails(): void
    {
        $summary = strstr($this->workflow(), '  summary:');
        $this->assertNotFalse($summary);

        $this->assertStringContainsString(
            'DEPENDENCY_CHECK_RESULT: ${{ needs.dependency-check.result }}',
            $summary
        );
        $this->assertStringContainsString(
            'Dependency checks did not complete successfully',
            $summary
        );
        $this->assertStringContainsString(
            'Composer advisory audit and OWASP Dependency-Check (--failOnCVSS 7) completed.',
            $summary
        );
        $this->assertStringContainsString(
            'OWASP Dependency-Check was skipped for a forked pull request',
            $summary
        );
    }

    public function testComposerAuditRunsBeforeOwaspEligibility(): void
    {
        $job = $this->dependencyCheckJob();

        $auditPos = strpos($job, 'Composer advisory audit');
        $eligibilityPos = strpos($job, 'Determine whether credentialed OWASP scans may run');
        $this->assertNotFalse($auditPos);
        $this->assertNotFalse($eligibilityPos);
        $this->assertLessThan(
            $eligibilityPos,
            $auditPos,
            'Composer audit must run for forks even when OWASP is skipped'
        );
    }

    private function workflow(): string
    {
        $workflow = file_get_contents(dirname(__DIR__, 3) . '/.github/workflows/ci.yml');
        $this->assertNotFalse($workflow);

        return $workflow;
    }

    private function dependencyCheckJob(): string
    {
        $job = strstr($this->workflow(), '  dependency-check:');
        $this->assertNotFalse($job);
        $job = strstr($job, "\n  summary:", true);
        $this->assertNotFalse($job);

        return $job;
    }

    private function owaspScanStep(string $job): string
    {
        $step = strstr($job, 'Run OWASP Dependency Check');
        $this->assertNotFalse($step);
        $step = strstr($step, "\n      - name: Upload Dependency Check report", true);
        $this->assertNotFalse($step);

        return $step;
    }
}
