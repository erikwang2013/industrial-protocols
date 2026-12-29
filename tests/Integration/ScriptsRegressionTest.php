<?php

/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\IndustrialProtocols\Tests\Integration;

use PHPUnit\Framework\TestCase;

class ScriptsRegressionTest extends TestCase
{
    /** @var string[] */
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeDir($dir);
        }
        $this->tempDirs = [];
    }

    public function testBuildTestReportMissingJunitFailsWithoutPhpWarning(): void
    {
        if (!is_file($this->repoRoot() . '/scripts/build-test-report.php')) {
            $this->markTestSkipped('scripts/build-test-report.php is dev-only');
        }

        $tmp = $this->makeRepoFixture();

        $result = $this->runProcess([PHP_BINARY, $tmp . '/scripts/build-test-report.php'], $tmp);

        $this->assertSame(1, $result['exit']);
        $this->assertStringContainsString('缺少 build/junit.xml', $result['stderr']);
        $this->assertStringNotContainsString('Warning', $result['stderr']);
    }

    public function testBuildTestReportWithoutCloverHasNoWarnings(): void
    {
        if (!is_file($this->repoRoot() . '/scripts/build-test-report.php')) {
            $this->markTestSkipped('scripts/build-test-report.php is dev-only');
        }

        $tmp = $this->makeRepoFixture();
        file_put_contents($tmp . '/build/junit.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="Integration" tests="2" assertions="5" errors="0" failures="0" skipped="0" time="0.01">
    <testsuite name="FixtureTest" file="/tmp/fixture/tests/Integration/FixtureTest.php" tests="2" assertions="5" errors="0" failures="0" skipped="0" time="0.01">
      <testcase name="testA" class="FixtureTest" classname="FixtureTest" file="/tmp/fixture/tests/Integration/FixtureTest.php" line="10" assertions="2" time="0.001"/>
      <testcase name="testB" class="FixtureTest" classname="FixtureTest" file="/tmp/fixture/tests/Integration/FixtureTest.php" line="20" assertions="3" time="0.001"/>
    </testsuite>
  </testsuite>
</testsuites>
XML);

        $result = $this->runProcess([PHP_BINARY, $tmp . '/scripts/build-test-report.php'], $tmp);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringContainsString('测试: 2 | 断言: 5', $result['stdout']);
        $this->assertStringContainsString('| ✅ tests/root | 2 | 5 | 0 | 0 | 0 | - |', $result['stdout']);
    }

    public function testReleaseScriptRefusesNonMainBranch(): void
    {
        $tmp = $this->makeRepoFixture();
        copy($this->repoRoot() . '/scripts/release.sh', $tmp . '/scripts/release.sh');
        $git = 'git -C ' . escapeshellarg($tmp);
        exec($git . ' init -q 2>&1', $output, $rc);
        $this->assertSame(0, $rc);
        exec($git . ' symbolic-ref HEAD refs/heads/dev', $output, $rc);
        $this->assertSame(0, $rc);

        $result = $this->runProcess(['bash', $tmp . '/scripts/release.sh'], $tmp);

        $this->assertSame(1, $result['exit']);
        $this->assertStringContainsString('main', $result['stderr']);
        $this->assertStringContainsString('dev', $result['stderr']);
        exec($git . ' branch --show-current', $branch);
        $this->assertSame('dev', trim(implode("\n", $branch)));
    }

    public function testReleaseScriptHandlesRepositoryWithoutSemverTags(): void
    {
        $tmp = $this->makeRepoFixture();
        copy($this->repoRoot() . '/scripts/release.sh', $tmp . '/scripts/release.sh');
        $git = 'git -C ' . escapeshellarg($tmp);
        $origin = $tmp . '/origin.git';
        exec('git init --bare -q ' . escapeshellarg($origin) . ' 2>&1', $output, $rc);
        $this->assertSame(0, $rc);
        exec($git . ' init -q 2>&1', $output, $rc);
        $this->assertSame(0, $rc);
        exec($git . ' symbolic-ref HEAD refs/heads/main', $output, $rc);
        $this->assertSame(0, $rc);
        exec($git . ' remote add origin ' . escapeshellarg($origin), $output, $rc);
        $this->assertSame(0, $rc);

        $result = $this->runProcess(['bash', $tmp . '/scripts/release.sh'], $tmp, "n\n");

        $this->assertSame(1, $result['exit']);
        $this->assertStringContainsString('最新版本: v0.0.0  下一个版本: v0.0.1', $result['stdout']);
        $this->assertStringContainsString('已取消', $result['stdout']);
        $this->assertStringNotContainsString('grep', $result['stderr']);
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    private function makeRepoFixture(): string
    {
        $tmp = sys_get_temp_dir() . '/industrial-scripts-' . bin2hex(random_bytes(6));
        mkdir($tmp . '/scripts', 0777, true);
        mkdir($tmp . '/build', 0777, true);
        $reportScript = $this->repoRoot() . '/scripts/build-test-report.php';
        if (is_file($reportScript)) {
            copy($reportScript, $tmp . '/scripts/build-test-report.php');
        }
        symlink($this->repoRoot() . '/vendor', $tmp . '/vendor');
        $this->tempDirs[] = $tmp;
        return $tmp;
    }

    /**
     * @param string[] $cmd
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runProcess(array $cmd, string $cwd, string $stdin = ''): array
    {
        $proc = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, $cwd);
        $this->assertIsResource($proc);
        if ($stdin !== '') {
            fwrite($pipes[0], $stdin);
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        return ['exit' => $exit, 'stdout' => (string) $stdout, 'stderr' => (string) $stderr];
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $path = $dir . '/' . $entry;
            if (is_link($path) || is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDir($path);
            }
        }
        rmdir($dir);
    }
}
