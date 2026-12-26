<?php

declare(strict_types=1);

use Sillbeam\Core\Console\Application;
use Sillbeam\Core\Console\Doctor\DoctorCommand;
use Sillbeam\Core\Tests\Support\SourceWorkspace;
use Sillbeam\Core\Tests\Support\TestApplicationKernel;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;

require dirname(__DIR__).'/vendor/autoload.php';

if ('--emit-architecture' === ($argv[1] ?? null)) {
    emitArchitectureReports($argv[2]);
    exit(0);
}

if (3 !== count($argv) || !preg_match('/^[a-f0-9]{40}$/D', $argv[2])) {
    fwrite(\STDERR, "Usage: php tools/generate-ide-contract-fixtures.php <new-directory> <full-source-revision>\n");
    exit(2);
}
$output = $argv[1];
if (file_exists($output) || !mkdir($output, 0777, true)) {
    throw new RuntimeException('Cannot create '.$output);
}
$cases = [];
$reports = [];
$save = static function (string $profile, string $case, object $data, int $exit, bool $accepted = true) use ($output, &$cases, &$reports): void {
    $file = $profile.'-'.$case.'.json';
    $reports[$file] = $data;
    $body = json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)."\n";
    file_put_contents($output.'/'.$file, $body);
    $cases[] = [
        'profile' => $profile, 'case' => $case, 'file' => $file, 'exit' => $exit,
        'accepted' => $accepted, 'sha256' => hash('sha256', $body),
    ];
};

foreach (['billing-orders-violation', 'billing-orders-valid', 'valid-empty', 'unavailable-with-finding', 'unavailable-without-finding', 'partial-valid'] as $case) {
    // Separate processes allow both Billing/Orders states to use the same class identities.
    $process = proc_open([\PHP_BINARY, __FILE__, '--emit-architecture', $case], [\STDIN, ['pipe', 'w'], \STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start the fixture for '.$case);
    }
    $json = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (0 !== proc_close($process) || false === $json) {
        throw new RuntimeException('Cannot generate the reports for '.$case);
    }
    foreach (json_decode($json, flags: \JSON_THROW_ON_ERROR) as [$profile, $name, $report, $exit]) {
        $save($profile, $name, $report, $exit);
    }
}

$source = new SourceWorkspace();
try {
    $source->write('config/bundles.php', '<?php return [\Sillbeam\Core\SillbeamCoreBundle::class => ["all" => true]];');
    $source->write('src/Kernel.php', '<?php namespace App; final class Kernel extends \Sillbeam\Core\Kernel\SillbeamKernel {}');
    $source->write('bin/console', '<?php use Sillbeam\Core\Console\Application; $app = new Application($kernel); $app->run();');
    $source->write('config/routes.yaml', 'sillbeam: {resource: ., type: sillbeam}');
    $source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/', exclude: '../src/{Module,Project}'}\n");
    foreach (['verified' => 0, 'action-required' => 1, 'repeated-service-check' => 2, 'empty-checks-usage' => 2] as $case => $expected) {
        if ('action-required' === $case) {
            $source->write('config/routes.yaml', '{}');
        } elseif ('repeated-service-check' === $case) {
            $source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/'}\n    Other\\: {resource: '%unknown%'}\n");
        }
        $arguments = ['--format' => 'json'];
        if ('empty-checks-usage' === $case) {
            $arguments['--unknown'] = true;
        }
        $tester = new CommandTester(new DoctorCommand($source->directory, 'test'));
        $exit = $tester->execute($arguments);
        if ($exit !== $expected) {
            throw new RuntimeException("$case/doctor exited $exit, expected $expected: ".$tester->getDisplay());
        }
        $body = str_replace($source->directory, '/contract-fixture/application', $tester->getDisplay());
        $save('doctor', $case, json_decode($body, flags: \JSON_THROW_ON_ERROR), $exit);
    }
} finally {
    $source->remove();
}

$copy = static fn (object $document): object => json_decode(json_encode($document, \JSON_THROW_ON_ERROR), flags: \JSON_THROW_ON_ERROR);
$live = $reports['live-billing-orders-violation.json'];
$data = $copy($live);
$data->analysis->status = 'valid';
$data->analysis->valid = true;
$save('live', 'invalid-valid-with-finding', $data, 0, false);
$data = $copy($live);
$data->diagnostics->findings[0]->diagnosis_id = null;
$save('live', 'invalid-missing-diagnosis', $data, 1, false);
$data = $copy($live);
$extra = $copy($data->diagnostics->diagnoses[0]);
$extra->id = 'D2';
$extra->correlation_key = $extra->correlation_version = null;
foreach ($extra->resolutions as $index => $resolution) {
    $resolution->id = 'R'.(count($extra->resolutions) + $index + 1);
}
$data->diagnostics->diagnoses[] = $extra;
++$data->summary->diagnosis_count;
$save('live', 'invalid-nonreciprocal-diagnosis', $data, 1, false);
$data = $copy($live);
++$data->summary->finding_count;
$save('live', 'invalid-finding-count', $data, 1, false);
$data = $copy($reports['legacy-billing-orders-violation.json']);
$data->status = 'valid';
$data->valid = true;
$save('legacy', 'invalid-valid-with-finding', $data, 0, false);
$data = $copy($reports['doctor-verified.json']);
$data->checks[0]->status = 'action required';
$data->summary = array_fill_keys(array_keys((array) $data->summary), 0);
$save('doctor', 'invalid-verified-with-action', $data, 0, false);
$data = $copy($reports['doctor-verified.json']);
$data->checks = [];
$data->summary = array_fill_keys(array_keys((array) $data->summary), 0);
$save('doctor', 'invalid-empty-verified', $data, 0, false);
file_put_contents($output.'/manifest.json', json_encode([
    'revision' => $argv[2], 'php' => \PHP_VERSION, 'cases' => $cases,
], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES)."\n");

/** @internal Emits captured CLI JSON for a single scenario. */
function emitArchitectureReports(string $case): void
{
    $reports = [];
    $source = new SourceWorkspace('IdeContractFixture');
    $external = new SourceWorkspace('IdeContractExternal');
    try {
        $source->write('config/packages/framework.yaml', 'framework: { secret: contract-fixture }');
        if (str_starts_with($case, 'billing-orders')) {
            $orders = $source->php('src/Module/Orders/OrdersModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule(id: "orders")] final class OrdersModule {}');
            $dependency = 'billing-orders-valid' === $case ? ', dependencies: [\\'.$orders.'::class]' : '';
            $source->php('src/Module/Billing/BillingModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule(id: "billing"'.$dependency.')] final class BillingModule {}');
            $order = $source->php('src/Module/Orders/Order.php', 'final class Order {}');
            $source->php('src/Module/Billing/Invoice.php', 'final class Invoice { public function __construct(public \\'.$order.' $order) {} }');
        } elseif ('unavailable-with-finding' === $case) {
            $source->php('src/Module/Billing/BillingModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule(dependencies: [""])] final class BillingModule {}');
        } elseif ('unavailable-without-finding' === $case) {
            $source->write('config/packages/sillbeam.yaml', 'sillbeam: { nonexistent_setting: true }');
        } elseif ('partial-valid' === $case) {
            $source->php('src/Module/Billing/BillingModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule(id: "billing")] final class BillingModule {}');
            $external->php('src/Module/Orders/OrdersModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule(id: "orders")] final class OrdersModule {}');
            $source->write('config/packages/sillbeam.yaml', "sillbeam:\n    discovery:\n        modules:\n            - { path: src/Module, namespace: '".$source->namespace."\\Module' }\n            - { path: '".$external->directory."/src/Module', namespace: '".$external->namespace."\\Module' }\n");
        }
        foreach (['legacy' => ['command' => 'sillbeam:architecture', '--format' => 'json'], 'live' => ['command' => 'sillbeam:api', '--profile' => 'live']] as $profile => $input) {
            // Legacy has no equivalent of the Live export-only partial exit.
            if ('legacy' === $profile && 'partial-valid' === $case) {
                continue;
            }
            $app = new Application(new TestApplicationKernel($source));
            $app->setAutoExit(false);
            $tester = new ApplicationTester($app);
            $exit = $tester->run($input, ['capture_stderr_separately' => true]);
            $expected = match ($case) {
                'billing-orders-violation' => 1,
                'unavailable-with-finding', 'unavailable-without-finding' => 2,
                'partial-valid' => 3,
                default => 0,
            };
            if ($exit !== $expected || '' !== $tester->getErrorOutput()) {
                throw new RuntimeException("$case/$profile exited $exit, expected $expected: ".$tester->getErrorOutput());
            }
            // Replace generated test paths while keeping absolute Legacy paths and relative Live paths.
            $body = str_replace([$source->directory, $external->directory], ['/contract-fixture/application', '/contract-fixture/external'], $tester->getDisplay());
            $name = 'legacy' === $profile && 'unavailable-without-finding' === $case ? 'invalid-configuration' : $case;
            $reports[] = [$profile, $name, json_decode($body, flags: \JSON_THROW_ON_ERROR), $exit];
        }
    } finally {
        $source->remove();
        $external->remove();
    }
    echo json_encode($reports, \JSON_THROW_ON_ERROR);
}
