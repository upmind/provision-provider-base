<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Registry;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredCategory;
use Upmind\ProvisionBase\TestStub\Fatal\MissingMethodProvider;

/**
 * A fatal error ends the process, so each case runs in a child process.
 */
class FatalBindErrorTest extends TestCase
{
    private const ONE_LINER = 'To start without the broken classes and list them, run: PROVISION_BIND_ERRORS=skip php artisan upmind:provision:summary';

    private string $logFile;

    protected function setUp(): void
    {
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('The function proc_open is not available');
        }

        $this->logFile = sys_get_temp_dir() . '/provision-fatal-bind-test-' . bin2hex(random_bytes(6)) . '.log';
    }

    protected function tearDown(): void
    {
        if (isset($this->logFile) && is_file($this->logFile)) {
            unlink($this->logFile);
        }
    }

    public function testFatalErrorDuringABindPrintsAndLogsTheBind(): void
    {
        [$code, $output, $errors, $records] = $this->runCase('bind');

        $this->assertSame(255, $code);
        $this->assertSame('', $output);
        $this->assertSame(
            "\nProvision provider declared/missing (" . MissingMethodProvider::class . '): '
                . "PHP ended the process during this bind.\n" . self::ONE_LINER . "\n",
            $errors
        );

        $this->assertCount(1, $records);
        $this->assertSame('error', $records[0]['level']);
        // The text of PHP is not the same in each PHP version.
        $this->assertStringStartsWith(
            'Provision provider declared/missing: PHP ended the process during this bind: Class '
                . MissingMethodProvider::class . ' contains 1 abstract method',
            $records[0]['message']
        );
        $this->assertStringEndsWith(
            '(' . DeclaredCategory::class . '::getInfo). ' . self::ONE_LINER,
            $records[0]['message']
        );
        $this->assertSame(
            [
                'type' => 'provider',
                'identifier' => 'missing',
                'category' => 'declared',
                'class' => MissingMethodProvider::class,
                'skipped' => false,
            ],
            $records[0]['context']
        );
    }

    public function testFatalErrorInTheSkipModeSaysWhyTheCheckDidNotRun(): void
    {
        [$code, , $errors, $records] = $this->runCase('skip-no-check');

        $this->assertSame(255, $code);
        $this->assertStringEndsWith(
            "PHP ended the process during this bind.\n"
                . "The registry cannot check classes in a child process: The function proc_open is not available.\n",
            $errors
        );
        $this->assertStringNotContainsString(self::ONE_LINER, $errors);

        // The first record is the warning of the check.
        $this->assertSame(['warning', 'error'], array_column($records, 'level'));
        $this->assertStringEndsWith('The function proc_open is not available.', $records[1]['message']);
    }

    public function testFatalErrorOutsideABindGivesNoHint(): void
    {
        [$code, , $errors, $records] = $this->runCase('after');

        $this->assertSame(255, $code);
        $this->assertSame('', $errors);
        $this->assertSame([], $records);
    }

    public function testProcessWithNoFatalErrorGivesNoHint(): void
    {
        [$code, $output, $errors, $records] = $this->runCase('none');

        $this->assertSame(0, $code);
        $this->assertSame('done', $output);
        $this->assertSame('', $errors);
        $this->assertSame([], $records);
    }

    /**
     * @return array{int, string, string, list<array{level: string, message: string, context: array<string, mixed>}>}
     *         Exit code, output, error output and log records
     */
    private function runCase(string $case): array
    {
        $autoload = dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName(), 2) . '/autoload.php';
        $script = dirname(__DIR__, 2) . '/Fixture/fatal_bind.php';

        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', $script, $autoload, $this->logFile, $case],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );

        if (!is_resource($process)) {
            $this->fail('The process did not start');
        }

        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        $code = proc_close($process);

        $records = [];

        foreach (is_file($this->logFile) ? file($this->logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
            $records[] = json_decode($line, true);
        }

        return [$code, $output, $errors, $records];
    }
}
