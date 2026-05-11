<?php

namespace HazemHammad\PostmanClone\Services\Reporting;

use HazemHammad\PostmanClone\Models\RunSession;
use XMLWriter;

/**
 * v0.4.4 — buffers `request.finished` / `request.skipped` events while the
 * `CollectionRunner` walks the request list, then on `close()` emits a JUnit
 * XML document compatible with the test-reporter parsers in GitHub Actions,
 * GitLab CI, and Bitbucket Pipelines.
 *
 * Shape: one `<testsuite>` per run session, one `<testcase>` per request
 * (skipped requests included so the count reflects "every request the runner
 * walked over"). Failures from assertion outcomes become `<failure>` children
 * with `message` set to the outcome reason and a CDATA body for the full
 * detail; transport-level errors (network, timeout, unresolved variable)
 * become `<error>` children instead.
 *
 * We deliberately stream into a single in-memory `XMLWriter` rather than
 * concatenating strings — XML escaping rules around CDATA, control chars,
 * and attribute quoting are too easy to get wrong by hand, and our test
 * suite validates the output by re-parsing it with `DOMDocument`.
 */
class JunitXmlReporter implements ReporterInterface
{
    /**
     * Buffered testcases, in the order their `request.finished` /
     * `request.skipped` events fired.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $cases = [];

    private string $suiteName = '';

    public function open(RunSession $session): void
    {
        $this->cases = [];
        $this->suiteName = sprintf('postman-clone session #%d', $session->id);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function event(string $type, array $payload): void
    {
        if ($type === 'session.started') {
            // Future: pull collection name out of the registry for a nicer
            // suite name. For now session id is unambiguous and stable.
            return;
        }

        if ($type === 'request.skipped') {
            $this->cases[] = [
                'name' => (string) ($payload['request_name'] ?? 'request'),
                'classname' => $this->suiteName,
                'time' => 0.0,
                'kind' => 'skipped',
            ];
            return;
        }

        if ($type === 'request.finished') {
            $this->cases[] = $this->buildFinishedCase($payload);
        }
    }

    public function close(): string
    {
        $writer = new XMLWriter();
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->setIndentString('  ');
        $writer->startDocument('1.0', 'UTF-8');

        $totalTests = count($this->cases);
        $totalFailures = 0;
        $totalErrors = 0;
        $totalSkipped = 0;
        $totalTimeSeconds = 0.0;

        foreach ($this->cases as $case) {
            $totalTimeSeconds += (float) $case['time'];
            if ($case['kind'] === 'failure') {
                $totalFailures++;
            } elseif ($case['kind'] === 'error') {
                $totalErrors++;
            } elseif ($case['kind'] === 'skipped') {
                $totalSkipped++;
            }
        }

        $writer->startElement('testsuites');
        $writer->writeAttribute('name', $this->suiteName);
        $writer->writeAttribute('tests', (string) $totalTests);
        $writer->writeAttribute('failures', (string) $totalFailures);
        $writer->writeAttribute('errors', (string) $totalErrors);

        if ($totalTests > 0) {
            $writer->startElement('testsuite');
            $writer->writeAttribute('name', $this->suiteName);
            $writer->writeAttribute('tests', (string) $totalTests);
            $writer->writeAttribute('failures', (string) $totalFailures);
            $writer->writeAttribute('errors', (string) $totalErrors);
            $writer->writeAttribute('skipped', (string) $totalSkipped);
            $writer->writeAttribute('time', $this->formatSeconds($totalTimeSeconds));

            foreach ($this->cases as $case) {
                $this->writeTestcase($writer, $case);
            }

            $writer->endElement(); // testsuite
        }

        $writer->endElement(); // testsuites
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function buildFinishedCase(array $payload): array
    {
        $name = (string) ($payload['request_name'] ?? 'request');
        $timingMs = (int) ($payload['timing_ms'] ?? 0);
        $timeSeconds = $timingMs / 1000.0;
        $ok = (bool) ($payload['ok'] ?? false);
        $errorKind = $payload['error_kind'] ?? null;

        $case = [
            'name' => $name,
            'classname' => $this->suiteName,
            'time' => $timeSeconds,
            'kind' => 'pass',
        ];

        if ($ok) {
            return $case;
        }

        // Transport / pre-flight failures (network, timeout, DNS, unresolved
        // variable) surface as `<error>` children — JUnit's convention is
        // "failure = the assertion didn't hold; error = the test itself
        // couldn't run".
        if ($errorKind !== null) {
            $case['kind'] = 'error';
            $case['error_type'] = (string) $errorKind;
            $case['error_message'] = (string) ($payload['error_message'] ?? $errorKind);
            return $case;
        }

        // Assertion failure(s). One `<failure>` child per failed outcome,
        // mirroring how PHPUnit + Jest reports surface multi-assert tests.
        $failures = [];
        $evaluation = $payload['evaluation'] ?? null;
        if (is_array($evaluation) && isset($evaluation['outcomes']) && is_array($evaluation['outcomes'])) {
            foreach ($evaluation['outcomes'] as $outcome) {
                if (! is_array($outcome) || ($outcome['ok'] ?? false) === true) {
                    continue;
                }
                $failures[] = [
                    'type' => (string) ($outcome['matcher'] ?? 'assertion')
                        . '.' . (string) ($outcome['operator'] ?? 'unknown'),
                    'message' => $this->summariseOutcome($outcome),
                    'detail' => (string) ($outcome['reason'] ?? ''),
                ];
            }
        }

        if ($failures === []) {
            // `ok=false` with no evaluation outcomes and no error_kind would
            // be a runner bug, but we don't want to silently swallow it —
            // surface as a generic failure so CI flags the run.
            $failures[] = [
                'type' => 'unknown',
                'message' => 'request reported not-ok with no diagnostic detail',
                'detail' => '',
            ];
        }

        $case['kind'] = 'failure';
        $case['failures'] = $failures;
        return $case;
    }

    /**
     * @param array<string, mixed> $outcome
     */
    private function summariseOutcome(array $outcome): string
    {
        $reason = (string) ($outcome['reason'] ?? '');
        if ($reason !== '') {
            // First line of the reason — JUnit `message` shows in test-list
            // summaries where multi-line strings get truncated visually.
            $newlinePos = strpos($reason, "\n");
            return $newlinePos === false ? $reason : substr($reason, 0, $newlinePos);
        }
        $matcher = (string) ($outcome['matcher'] ?? 'assertion');
        $operator = (string) ($outcome['operator'] ?? 'unknown');
        return sprintf('%s %s failed', $matcher, $operator);
    }

    /**
     * @param array<string, mixed> $case
     */
    private function writeTestcase(XMLWriter $writer, array $case): void
    {
        $writer->startElement('testcase');
        $writer->writeAttribute('name', (string) $case['name']);
        $writer->writeAttribute('classname', (string) $case['classname']);
        $writer->writeAttribute('time', $this->formatSeconds((float) $case['time']));

        if ($case['kind'] === 'skipped') {
            $writer->startElement('skipped');
            $writer->endElement();
        } elseif ($case['kind'] === 'error') {
            $writer->startElement('error');
            $writer->writeAttribute('message', $this->safeAttr((string) ($case['error_message'] ?? '')));
            $writer->writeAttribute('type', $this->safeAttr((string) ($case['error_type'] ?? '')));
            $detail = (string) ($case['error_message'] ?? '');
            if ($detail !== '') {
                $writer->writeCdata($this->safeCdata($detail));
            }
            $writer->endElement();
        } elseif ($case['kind'] === 'failure') {
            /** @var array<int, array<string, string>> $failures */
            $failures = $case['failures'] ?? [];
            foreach ($failures as $failure) {
                $writer->startElement('failure');
                $writer->writeAttribute('message', $this->safeAttr($failure['message'] ?? ''));
                $writer->writeAttribute('type', $this->safeAttr($failure['type'] ?? ''));
                $detail = $failure['detail'] ?? '';
                if ($detail !== '') {
                    $writer->writeCdata($this->safeCdata($detail));
                }
                $writer->endElement();
            }
        }

        $writer->endElement(); // testcase
    }

    private function formatSeconds(float $seconds): string
    {
        return number_format($seconds, 3, '.', '');
    }

    /**
     * Strip control chars that are illegal in XML 1.0 attribute values
     * (everything below U+0020 except tab/newline/carriage-return).
     */
    private function safeAttr(string $value): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;
    }

    /**
     * `]]>` is the only character sequence that's illegal inside a CDATA
     * section — split it so the closing token can't appear mid-payload.
     * Also strip the same XML-1.0-illegal control bytes.
     */
    private function safeCdata(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;
        return str_replace(']]>', ']]]]><![CDATA[>', $value);
    }
}
