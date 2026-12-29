<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class DevKitProvenanceTest extends TestCase
{
    #[Test]
    public function theWorkflowChecksTheDevKitBeforeItRunsAnyGate(): void
    {
        $root = dirname(__DIR__, 2);
        $workflow = (string) file_get_contents($root . '/.github/workflows/ci.yml');
        $installer = (string) file_get_contents($root . '/tools/ci/install-admitted-devkit.sh');

        foreach (['GH_CLI_SHA256', 'KCODE_SHA256', 'KCODE_BUNDLE_SHA256'] as $digest) {
            self::assertMatchesRegularExpression("/^  $digest: '[a-f0-9]{64}'$/m", $workflow);
        }
        foreach (['KCODE_TAG_OBJECT', 'KCODE_SOURCE_COMMIT'] as $revision) {
            self::assertMatchesRegularExpression("/^  $revision: '[a-f0-9]{40}'$/m", $workflow);
        }
        self::assertMatchesRegularExpression("/^  GH_CLI_VERSION: '[0-9]+\\.[0-9]+\\.[0-9]+'$/m", $workflow);
        self::assertMatchesRegularExpression("/^  KCODE_VERSION: '[0-9]+\\.[0-9]+\\.[0-9]+'$/m", $workflow);
        self::assertSame(2, substr_count($workflow, 'run: bash tools/ci/install-admitted-devkit.sh'));
        self::assertMatchesRegularExpression('/run: bash tools\/ci\/install-admitted-devkit\.sh\s+- name: Install the tools of devkit\.lock\s+run: kcode init/', $workflow);
        self::assertMatchesRegularExpression('/run: bash tools\/ci\/install-admitted-devkit\.sh\s+- run: kcode init/', $workflow);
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
