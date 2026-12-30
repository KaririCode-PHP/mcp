<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance;

use KaririCode\Mcp\Tests\Support\SourceTree;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Specification §32.1: the workflow runs no tool that it did not check. */
#[Group('fail-closed')]
final class DevKitProvenanceTest extends TestCase
{
    private const string INSTALL = 'run: bash tools/ci/install-admitted-devkit.sh';

    #[Test]
    public function theDevKitAndItsVerifierArePinned(): void
    {
        $workflow = SourceTree::read('.github/workflows/ci.yml');

        foreach (['GH_CLI_SHA256', 'KCODE_SHA256', 'KCODE_BUNDLE_SHA256'] as $digest) {
            self::assertMatchesRegularExpression("/^  $digest: '[a-f0-9]{64}'$/m", $workflow);
        }
        foreach (['KCODE_TAG_OBJECT', 'KCODE_SOURCE_COMMIT'] as $revision) {
            self::assertMatchesRegularExpression("/^  $revision: '[a-f0-9]{40}'$/m", $workflow);
        }
        foreach (['GH_CLI_VERSION', 'KCODE_VERSION'] as $version) {
            self::assertMatchesRegularExpression("/^  $version: '[0-9]+\\.[0-9]+\\.[0-9]+'$/m", $workflow);
        }
    }

    #[Test]
    public function aJobRunsTheDevKitOnlyAfterItWasChecked(): void
    {
        $jobs = preg_split('/^  (?=[a-z-]+:$)/m', (string) strstr(SourceTree::read('.github/workflows/ci.yml'), "\njobs:\n"), flags: PREG_SPLIT_NO_EMPTY);
        self::assertIsArray($jobs);
        self::assertNotSame([], preg_grep('/' . preg_quote(self::INSTALL, '/') . '/', $jobs));

        foreach ($jobs as $job) {
            // The names of the steps may name it: they run nothing.
            $before = (string) preg_replace('/^ *(- )?name: .*$/m', '', explode(self::INSTALL, $job, 2)[0]);

            self::assertDoesNotMatchRegularExpression('/kcode|composer (check|coverage|mutation|perf-|sbom|security|spec-check|test)|count-instructions/', $before);
        }
    }

    #[Test]
    public function theInstallerChecksTheTagTheDigestAndTheAttestation(): void
    {
        $installer = SourceTree::read('tools/ci/install-admitted-devkit.sh');

        foreach ([
            'set -euo pipefail',
            '.verification.verified == true',
            '.verification.reason == "valid"',
            'sha256sum -c kcode.phar.sha256',
            'sha256sum -c -',
            'https://github.com/cli/cli/releases/download/',
            '"$verifier" --version',
            '"$verifier" attestation verify kcode.phar',
            '--signer-workflow',
            '--source-ref refs/heads/main',
            '--source-digest "$KCODE_SOURCE_COMMIT"',
            '--deny-self-hosted-runners --format json',
            'verified-attestation.json',
            'type == "array" and length > 0',
        ] as $control) {
            self::assertStringContainsString($control, $installer);
        }
    }
}
