<?php

namespace HazemHammad\PostmanClone\Console;

use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Collections\CollectionRegistry;
use HazemHammad\PostmanClone\Services\Reporting\JsonReporter;
use HazemHammad\PostmanClone\Services\Reporting\JunitXmlReporter;
use HazemHammad\PostmanClone\Services\Reporting\ReporterInterface;
use HazemHammad\PostmanClone\Services\Running\CollectionRunner;
use HazemHammad\PostmanClone\Services\Running\IterationData;
use HazemHammad\PostmanClone\Services\Running\RunSessionDto;
use HazemHammad\PostmanClone\Services\Storage\StorageInterface;
use Illuminate\Console\Command;

/**
 * v0.4.3 — drives `CollectionRunner` from the CLI. Newman-equivalent for the
 * self-hosted Laravel package. Designed to be the exact entry point CI
 * pipelines call: deterministic exit codes, machine-readable reports via
 * `--report=type:path`, and a TTY-friendly progress line per request on
 * stderr so live `tail -f` works.
 *
 * Storage is forced to `memory` by default — CI runs would otherwise grow
 * the run-history table on every pipeline tick. Pass `--persist` to opt
 * back into the configured `database` driver (useful for local debugging
 * where you want the SPA to show the CLI run afterwards).
 */
class RunCommand extends Command
{
    protected $signature = 'postman-clone:run
                            {collection : Collection id or relative path}
                            {--env= : Environment id}
                            {--report=* : Reporters in form type:path (junit:foo.xml,json:bar.json — repeatable)}
                            {--bail : Stop on first failure}
                            {--filter= : Filter expression (name:<sub> or bare substring; tag:<x> reserved for v0.4.7+)}
                            {--data= : Path to a CSV (header row) or JSON (array of objects) data file; each row drives one iteration with its values injected as transient variables}
                            {--iterations=1 : Number of iterations per request (ignored if --data is set — row count drives iterations)}
                            {--persist : Write run history through the configured database driver instead of the in-memory CI default}';

    protected $description = 'Run a collection (or filtered subset) from the CLI with optional JUnit/JSON reports. Newman-equivalent. Exit 0=all pass, 1=any failure, 2=infrastructure error.';

    /** Exit codes — match the documented contract for CI consumers. */
    private const EXIT_OK = 0;

    private const EXIT_FAILED = 1;

    private const EXIT_INFRA = 2;

    public function handle(CollectionRegistry $registry, CollectionRunner $runner): int
    {
        // CI default: don't pollute the history table on every pipeline tick.
        // Opt back into persistent storage explicitly via --persist. We
        // also flush the singleton StorageInterface binding so a previously
        // resolved DatabaseStorage instance doesn't leak through the next
        // resolution path (`HistoryRecorder` reads it via the container).
        if (! $this->option('persist')) {
            config()->set('postman-clone.storage.driver', 'memory');
            $this->laravel->forgetInstance(StorageInterface::class);
        }

        $collectionArg = (string) $this->argument('collection');
        $collectionId = $this->resolveCollectionId($registry, $collectionArg);
        if ($collectionId === null) {
            $this->error("Collection not found: {$collectionArg}");
            return self::EXIT_INFRA;
        }

        // Parse --report flags up front. A typo in one of them shouldn't
        // surface only at close() time after the whole collection ran.
        try {
            /** @var array<int, string> $reportArgs */
            $reportArgs = (array) $this->option('report');
            $reportTargets = $this->parseReportTargets($reportArgs);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::EXIT_INFRA;
        }

        // v0.4.7 — parse --data into iteration rows before constructing the
        // DTO. Errors here are infra-class (the user pointed us at a missing
        // / malformed file) so we exit 2 rather than letting the runner
        // start.
        $dataRows = [];
        $dataPath = $this->option('data');
        if ($dataPath !== null && $dataPath !== '') {
            try {
                $dataRows = IterationData::fromFile((string) $dataPath);
            } catch (\InvalidArgumentException $e) {
                $this->error($e->getMessage());
                return self::EXIT_INFRA;
            }
            if ($dataRows === []) {
                $this->error("Iteration data file '{$dataPath}' produced zero rows.");
                return self::EXIT_INFRA;
            }
        }

        $iterations = (int) ($this->option('iterations') ?? 1);
        if ($iterations < 1) {
            $iterations = 1;
        }

        $dto = new RunSessionDto(
            collectionId: $collectionId,
            folderId: null,
            environmentId: $this->option('env') !== null ? (string) $this->option('env') : null,
            bail: (bool) $this->option('bail'),
            filter: $this->option('filter') !== null ? (string) $this->option('filter') : null,
            iterations: $iterations,
            dataRows: $dataRows,
        );

        $session = RunSession::create([
            'collection_id' => $collectionId,
            'status' => 'pending',
        ]);

        $progress = new ProgressReporter($this);
        $reporters = [$progress];
        foreach ($reportTargets as $target) {
            $reporters[] = $target['reporter'];
        }
        // FanOutReporter forwards `open`/`event` to every child and calls
        // `close()` on each one in turn — the JUnit/JSON reporters
        // finalise their internal buffers during that call, then we read
        // each rendered string back via the reporter handle we kept in
        // $reportTargets and persist it to disk below.
        $fanout = new FanOutReporter($reporters);

        try {
            $renderedByIndex = $fanout->runAndCapture($runner, $session, $dto);
        } catch (\RuntimeException $e) {
            // RequestFilter::matches throws for `tag:` — surface as infra
            // error per the documented exit-code contract.
            if (str_starts_with($e->getMessage(), 'tag: filter')) {
                $this->error($e->getMessage());
                return self::EXIT_INFRA;
            }
            throw $e;
        }

        foreach ($reportTargets as $i => $target) {
            // Children sit at indices 1..N inside FanOutReporter (slot 0 is
            // the ProgressReporter we always prepend), so each report
            // target's rendered output lives at $renderedByIndex[$i + 1].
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
            '<options=bold>Run #%d</> — %s. Total %d, passed %d, failed %d, skipped %d.',
            $session->id,
            $session->status,
            $session->total,
            $session->passed,
            $session->failed,
            $session->skipped,
        ));

        return $session->failed > 0 ? self::EXIT_FAILED : self::EXIT_OK;
    }

    /**
     * Resolve the user-supplied collection argument to a registry id.
     * Accepts either a registry id directly (`cfg:...` / `up:...`) or a
     * filesystem path matching a configured collection. Returning `null`
     * means the caller should exit with EXIT_INFRA.
     */
    private function resolveCollectionId(CollectionRegistry $registry, string $arg): ?string
    {
        if ($registry->find($arg) !== null) {
            return $arg;
        }

        $candidates = [$arg, realpath($arg) ?: null, getcwd() . '/' . $arg];
        foreach ($registry->all() as $entry) {
            foreach ($candidates as $candidate) {
                if ($candidate === null) {
                    continue;
                }
                if ($entry['path'] === $candidate || realpath($entry['path']) === realpath($candidate)) {
                    return $entry['id'];
                }
            }
        }

        return null;
    }

    /**
     * Parse `--report` flag values into reporter instances + target paths.
     *
     * @param array<int, string> $reportArgs
     * @return array<int, array{type:string, path:string, reporter:ReporterInterface, rendered:string}>
     */
    private function parseReportTargets(array $reportArgs): array
    {
        $targets = [];
        foreach ($reportArgs as $arg) {
            $arg = (string) $arg;
            $sep = strpos($arg, ':');
            if ($sep === false || $sep === 0 || $sep === strlen($arg) - 1) {
                throw new \InvalidArgumentException(
                    "Invalid --report value '{$arg}'. Expected form type:path (e.g. junit:./report.xml)."
                );
            }
            $type = substr($arg, 0, $sep);
            $path = substr($arg, $sep + 1);
            $reporter = match ($type) {
                'junit' => new JunitXmlReporter(),
                'json' => new JsonReporter(),
                default => throw new \InvalidArgumentException(
                    "Unknown reporter '{$type}'. Supported: junit, json."
                ),
            };
            $targets[] = [
                'type' => $type,
                'path' => $path,
                'reporter' => $reporter,
                'rendered' => '',
            ];
        }
        return $targets;
    }

    /**
     * Write a report file, creating the parent directory if needed. Errors
     * bubble up so the caller can surface them as infra failures.
     */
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
 * Fans `CollectionRunner` lifecycle events out to N downstream reporters.
 * Lives in the same file because it has no purpose outside the CLI command
 * — the controller route uses SSE which only ever streams to one client.
 *
 * After `close()` fires on each child reporter, the rendered output is
 * stored on the parent so {@see RunCommand} can flush each one to its
 * target path. We capture rendered strings here rather than re-calling
 * `close()` later because some reporters are stateful (the JUnit XMLWriter
 * is finalised on first close()).
 *
 * @internal
 */
class FanOutReporter implements ReporterInterface
{
    /** @var array<int, ReporterInterface> */
    private array $children;

    /** @var array<int, string> Rendered output captured during close(). */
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
        // Drive close() on every child so each one finalises its buffer.
        // We keep the rendered strings keyed by child index so the caller
        // can flush them to disk after CollectionRunner returns.
        $this->rendered = [];
        $combined = '';
        foreach ($this->children as $index => $child) {
            $out = $child->close();
            $this->rendered[$index] = $out;
            $combined .= $out;
        }
        return $combined;
    }

    /**
     * Run the collection and return each child reporter's rendered
     * close()-output, keyed by child index. Sugar around the runner call
     * so the command site reads top-to-bottom without leaking the
     * `rendered` array into the public reporter contract.
     *
     * @return array<int, string>
     */
    public function runAndCapture(CollectionRunner $runner, RunSession $session, RunSessionDto $dto): array
    {
        $runner->run($session, $dto, $this);
        return $this->rendered;
    }
}

/**
 * TTY-friendly progress reporter. Emits one line to stdout per request as
 * `[N/?] PASS GET /orders 142ms` so `tail -f` and CI log scrubbers stay
 * readable. Total count is unknown when the runner starts (it lives inside
 * `CollectionRunner::resolveRequests`), so the numerator increments while
 * the denominator stays `?` — the final summary line in {@see RunCommand}
 * shows the true totals.
 *
 * @internal
 */
class ProgressReporter implements ReporterInterface
{
    private int $index = 0;

    /** Method last seen on `request.started`, looked up on `request.finished`. */
    private string $pendingMethod = '';

    public function __construct(private readonly Command $command) {}

    public function open(RunSession $session): void
    {
        $this->index = 0;
        $this->pendingMethod = '';
    }

    public function event(string $type, array $payload): void
    {
        if ($type === 'request.started') {
            // `request.finished` doesn't carry method/url (CollectionRunner
            // intentionally keeps that payload minimal), so cache it here.
            $this->pendingMethod = (string) ($payload['method'] ?? '');
            return;
        }

        if ($type === 'request.skipped') {
            $this->index++;
            $name = (string) ($payload['request_name'] ?? 'request');
            $this->command->getOutput()->writeln(sprintf('[%d/?] <fg=yellow>SKIP</> %s', $this->index, $name));
            return;
        }

        if ($type === 'request.finished') {
            $this->index++;
            $ok = (bool) ($payload['ok'] ?? false);
            $verdict = $ok ? '<fg=green>PASS</>' : '<fg=red>FAIL</>';
            $name = (string) ($payload['request_name'] ?? 'request');
            $timing = (int) ($payload['timing_ms'] ?? 0);
            $method = $this->pendingMethod !== '' ? $this->pendingMethod : 'REQ';
            $this->command->getOutput()->writeln(sprintf(
                '[%d/?] %s %s %s %dms',
                $this->index,
                $verdict,
                $method,
                $name,
                $timing,
            ));
            $this->pendingMethod = '';
        }
    }

    public function close(): string
    {
        return '';
    }
}
