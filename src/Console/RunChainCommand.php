<?php

namespace HazemHammad\PostmanClone\Console;

use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Chains\Chain;
use HazemHammad\PostmanClone\Services\Chains\ChainLoader;
use HazemHammad\PostmanClone\Services\Chains\ChainRunner;
use HazemHammad\PostmanClone\Services\Chains\ChainStep;
use HazemHammad\PostmanClone\Services\Reporting\JsonReporter;
use HazemHammad\PostmanClone\Services\Reporting\JunitXmlReporter;
use HazemHammad\PostmanClone\Services\Reporting\ReporterInterface;
use HazemHammad\PostmanClone\Services\Storage\StorageInterface;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * v0.6.6 — CLI driver for `ChainRunner`. Mirrors the surface of
 * `postman-clone:run` so CI integrations already wired up for collection
 * runs only have to pick a different subcommand. Exit codes follow the
 * same contract: 0 = all passed, 1 = chain failed, 2 = infrastructure
 * error (bad path, missing chain, malformed report flag, ...).
 *
 * Storage defaults to in-memory just like `RunCommand` — CI runs should
 * not bloat the history table on every tick. `--persist` opts back into
 * the configured database driver for local debugging where the SPA's
 * history view is useful.
 *
 * `--bail` overrides every step's per-step `on_fail` to `stop`. We don't
 * touch the underlying chain spec; instead `ChainRunner` reads the
 * overridden chain on disk indirectly via this command's runtime
 * mutation of the in-memory `Chain` object.
 */
class RunChainCommand extends Command
{
    protected $signature = 'postman-clone:run-chain
                            {chain : Path to a .yml / .yaml / .json chain file}
                            {--env= : Environment id (overrides the chain default_environment)}
                            {--report=* : Reporters in form type:path (junit:foo.xml,json:bar.json — repeatable)}
                            {--bail : Stop on first step failure (overrides per-step on_fail)}
                            {--persist : Write run history through the configured database driver instead of the in-memory CI default}';

    protected $description = 'Run a chain DSL file end-to-end. Exit 0=all pass, 1=any step failed, 2=infrastructure error.';

    private const EXIT_OK = 0;

    private const EXIT_FAILED = 1;

    private const EXIT_INFRA = 2;

    public function handle(ChainRunner $runner): int
    {
        if (! $this->option('persist')) {
            config()->set('postman-clone.storage.driver', 'memory');
            $this->laravel->forgetInstance(StorageInterface::class);
            // ChainRunner takes HistoryRecorder via container; flushing
            // forces the next resolution to pick up the memory driver.
            $this->laravel->forgetInstance(\HazemHammad\PostmanClone\Services\History\HistoryRecorder::class);
            $runner = $this->laravel->make(ChainRunner::class);
        }

        $path = (string) $this->argument('chain');

        try {
            $chain = ChainLoader::loadFromFile($path);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::EXIT_INFRA;
        }

        try {
            /** @var array<int, string> $reportArgs */
            $reportArgs = (array) $this->option('report');
            $reportTargets = $this->parseReportTargets($reportArgs);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::EXIT_INFRA;
        }

        // --bail short-circuits per-step policy. We mutate a freshly
        // built chain (the loaded `Chain` is local to this invocation
        // and not shared) so ChainRunner reads our overrides on the
        // next iteration. Cheaper than threading a `bail` flag through
        // every method on ChainRunner.
        if ($this->option('bail')) {
            $chain = $this->forceBailPolicy($chain);
        }

        $session = RunSession::create([
            'collection_id' => 'chain:' . $chain->id,
            'status' => 'pending',
        ]);

        $progress = new ChainProgressReporter($this);
        $reporters = [$progress];
        foreach ($reportTargets as $target) {
            $reporters[] = $target['reporter'];
        }
        $fanout = new ChainFanOutReporter($reporters);

        $envOption = $this->option('env');
        $envId = is_string($envOption) && $envOption !== '' ? $envOption : null;

        $runner->run($chain, $session, $fanout, $envId);
        $renderedByIndex = $fanout->rendered();

        foreach ($reportTargets as $i => $target) {
            $rendered = $renderedByIndex[$i + 1] ?? '';
            try {
                $this->writeReport($target['path'], $rendered);
            } catch (\Throwable $e) {
                $this->error("Failed to write report {$target['path']}: {$e->getMessage()}");

                return self::EXIT_INFRA;
            }
        }

        $session->refresh();
        $this->newLine();
        $this->line(sprintf(
            '<options=bold>Chain run #%d</> — %s. Total %d, passed %d, failed %d.',
            $session->id,
            $session->status,
            $session->total,
            $session->passed,
            $session->failed,
        ));

        return $session->status === 'passed' ? self::EXIT_OK : self::EXIT_FAILED;
    }

    /**
     * Rebuild the chain with every step's on_fail forced to `stop`.
     * Each `ChainStep` is immutable so we construct fresh ones; the
     * cost is one allocation per step which is negligible compared to
     * a single HTTP round-trip.
     */
    private function forceBailPolicy(Chain $chain): Chain
    {
        $newSteps = [];
        foreach ($chain->steps as $step) {
            $cfg = $step->config;
            $cfg['on_fail'] = ['policy' => 'stop'];
            $newSteps[] = new ChainStep($step->type, $step->name, $cfg);
        }

        return new Chain($chain->id, $chain->name, $newSteps, $chain->defaultEnvironment);
    }

    /**
     * @param  array<int, string>  $reportArgs
     * @return array<int, array{type:string, path:string, reporter:ReporterInterface}>
     */
    private function parseReportTargets(array $reportArgs): array
    {
        $targets = [];
        foreach ($reportArgs as $arg) {
            $arg = (string) $arg;
            $sep = strpos($arg, ':');
            if ($sep === false || $sep === 0 || $sep === strlen($arg) - 1) {
                throw new InvalidArgumentException(
                    "Invalid --report value '{$arg}'. Expected form type:path (e.g. junit:./report.xml)."
                );
            }
            $type = substr($arg, 0, $sep);
            $path = substr($arg, $sep + 1);
            $reporter = match ($type) {
                'junit' => new JunitXmlReporter(),
                'json' => new JsonReporter(),
                default => throw new InvalidArgumentException(
                    "Unknown reporter '{$type}'. Supported: junit, json."
                ),
            };
            $targets[] = [
                'type' => $type,
                'path' => $path,
                'reporter' => $reporter,
            ];
        }

        return $targets;
    }

    private function writeReport(string $path, string $contents): void
    {
        $dir = dirname($path);
        if ($dir !== '' && $dir !== '.' && ! is_dir($dir)) {
            if (! @mkdir($dir, 0775, recursive: true) && ! is_dir($dir)) {
                throw new \RuntimeException("Could not create directory {$dir}");
            }
        }
        $written = @file_put_contents($path, $contents);
        if ($written === false) {
            throw new \RuntimeException("Could not write {$path}");
        }
    }
}

/**
 * Fans events out to N downstream reporters and captures each child's
 * `close()` output so the command can flush them to disk. Sibling of
 * the `FanOutReporter` inside `RunCommand`; kept separate because that
 * one is `@internal` and tied to `CollectionRunner::run` signature.
 *
 * @internal
 */
class ChainFanOutReporter implements ReporterInterface
{
    /** @var array<int, ReporterInterface> */
    private array $children;

    /** @var array<int, string> */
    private array $rendered = [];

    /** @param array<int, ReporterInterface> $children */
    public function __construct(array $children)
    {
        $this->children = $children;
    }

    public function open(RunSession $session): void
    {
        foreach ($this->children as $child) {
            $child->open($session);
        }
    }

    public function event(string $type, array $payload): void
    {
        foreach ($this->children as $child) {
            $child->event($type, $payload);
        }
    }

    public function close(): string
    {
        $this->rendered = [];
        $combined = '';
        foreach ($this->children as $index => $child) {
            $out = $child->close();
            $this->rendered[$index] = $out;
            $combined .= $out;
        }

        return $combined;
    }

    /** @return array<int, string> */
    public function rendered(): array
    {
        return $this->rendered;
    }
}

/**
 * TTY-friendly progress reporter for chain runs. One line per finished
 * step: `[N/M] PASS extract Capture token` or `[N/M] FAIL request List orders (assertions failed)`.
 *
 * Why not reuse `ProgressReporter` from `RunCommand`? That one is
 * shaped around `request.*` events and prints HTTP-method-flavoured
 * lines; chains have non-request step types (`extract`, `set`,
 * `assert`, `delay`) whose progress lines would look wrong with a
 * fabricated method label.
 *
 * @internal
 */
class ChainProgressReporter implements ReporterInterface
{
    private int $index = 0;

    public function __construct(private readonly Command $command) {}

    public function open(RunSession $session): void
    {
        $this->index = 0;
    }

    public function event(string $type, array $payload): void
    {
        if ($type === 'session.started') {
            // ChainRunner doesn't pass a step count up; we just show
            // ?/? while in flight. The final summary line below the
            // run is the authoritative count.
            return;
        }

        if ($type === 'step.finished') {
            // Only show the *final* attempt of a retried step so the
            // progress feed stays readable. Retries appear in the
            // reporter event stream for JUnit/JSON consumers.
            if (! (bool) ($payload['final'] ?? true)) {
                return;
            }
            $this->index++;
            $ok = (bool) ($payload['ok'] ?? false);
            $verdict = $ok ? '<fg=green>PASS</>' : '<fg=red>FAIL</>';
            $stepType = (string) ($payload['step_type'] ?? 'step');
            $name = (string) ($payload['step_name'] ?? 'step');
            $reason = $payload['reason'] ?? null;
            $tail = ($ok || ! is_string($reason)) ? '' : " ({$reason})";
            $this->command->getOutput()->writeln(sprintf(
                '[%d/?] %s %s %s%s',
                $this->index,
                $verdict,
                $stepType,
                $name,
                $tail,
            ));
        }
    }

    public function close(): string
    {
        return '';
    }
}
