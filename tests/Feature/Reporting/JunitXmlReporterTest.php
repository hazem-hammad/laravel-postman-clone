<?php

use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Reporting\JunitXmlReporter;

function junitSession(int $id = 42): RunSession
{
    $session = new RunSession();
    $session->id = $id;
    $session->collection_id = 'cfg:demo';
    $session->status = 'pending';
    return $session;
}

function parseJunit(string $xml): DOMDocument
{
    libxml_use_internal_errors(true);
    libxml_clear_errors();
    $doc = new DOMDocument();
    $loaded = $doc->loadXML($xml);
    $errors = libxml_get_errors();
    libxml_clear_errors();
    expect($loaded)->toBeTrue();
    expect($errors)->toBe([]);
    return $doc;
}

it('emits a valid empty <testsuites tests="0"> for a session with no events', function (): void {
    $reporter = new JunitXmlReporter();
    $reporter->open(junitSession());
    $reporter->event('session.started', ['session_id' => 42]);
    $reporter->event('session.finished', ['session_id' => 42, 'status' => 'passed', 'total' => 0, 'passed' => 0, 'failed' => 0, 'skipped' => 0]);
    $xml = $reporter->close();

    $doc = parseJunit($xml);
    $root = $doc->documentElement;
    expect($root->tagName)->toBe('testsuites');
    expect($root->getAttribute('tests'))->toBe('0');
    expect($root->getAttribute('failures'))->toBe('0');
    expect($root->getElementsByTagName('testsuite')->length)->toBe(0);
});

it('counts 3 testcases with 1 failure and surfaces the assertion reason in <failure message>', function (): void {
    $reporter = new JunitXmlReporter();
    $reporter->open(junitSession());

    $reporter->event('request.finished', [
        'index' => 0,
        'request_id' => 'r1',
        'request_name' => 'GET /health',
        'ok' => true,
        'response_status' => 200,
        'timing_ms' => 142,
        'error_kind' => null,
        'evaluation' => ['passed' => true, 'outcomes' => [], 'extracted' => []],
    ]);
    $reporter->event('request.finished', [
        'index' => 1,
        'request_id' => 'r2',
        'request_name' => 'POST /login',
        'ok' => false,
        'response_status' => 500,
        'timing_ms' => 89,
        'error_kind' => null,
        'evaluation' => [
            'passed' => false,
            'outcomes' => [
                [
                    'id' => 'a1',
                    'matcher' => 'status',
                    'operator' => 'equals',
                    'expected' => 200,
                    'actual' => 500,
                    'ok' => false,
                    'reason' => 'status: expected 200, got 500',
                ],
            ],
            'extracted' => [],
        ],
    ]);
    $reporter->event('request.finished', [
        'index' => 2,
        'request_id' => 'r3',
        'request_name' => 'GET /me',
        'ok' => true,
        'response_status' => 200,
        'timing_ms' => 33,
        'error_kind' => null,
        'evaluation' => null,
    ]);

    $xml = $reporter->close();
    $doc = parseJunit($xml);

    $root = $doc->documentElement;
    expect($root->getAttribute('tests'))->toBe('3');
    expect($root->getAttribute('failures'))->toBe('1');

    $suites = $doc->getElementsByTagName('testsuite');
    expect($suites->length)->toBe(1);
    $suite = $suites->item(0);
    expect($suite->getAttribute('tests'))->toBe('3');
    expect($suite->getAttribute('failures'))->toBe('1');
    expect($suite->getAttribute('time'))->toBe('0.264'); // 142+89+33 ms

    $cases = $doc->getElementsByTagName('testcase');
    expect($cases->length)->toBe(3);

    $failed = $cases->item(1);
    expect($failed->getAttribute('name'))->toBe('POST /login');
    expect($failed->getAttribute('time'))->toBe('0.089');
    $failures = $failed->getElementsByTagName('failure');
    expect($failures->length)->toBe(1);
    expect($failures->item(0)->getAttribute('message'))->toBe('status: expected 200, got 500');
    expect($failures->item(0)->getAttribute('type'))->toBe('status.equals');
});

it('emits <error> for transport errors instead of <failure>', function (): void {
    $reporter = new JunitXmlReporter();
    $reporter->open(junitSession());

    $reporter->event('request.finished', [
        'index' => 0,
        'request_id' => 'r1',
        'request_name' => 'GET /timeout',
        'ok' => false,
        'response_status' => null,
        'timing_ms' => 5000,
        'error_kind' => 'timeout',
        'error_message' => 'cURL error 28: connection timed out after 5000ms',
        'evaluation' => null,
    ]);

    $xml = $reporter->close();
    $doc = parseJunit($xml);

    $cases = $doc->getElementsByTagName('testcase');
    expect($cases->length)->toBe(1);
    $case = $cases->item(0);
    expect($case->getElementsByTagName('failure')->length)->toBe(0);

    $errors = $case->getElementsByTagName('error');
    expect($errors->length)->toBe(1);
    expect($errors->item(0)->getAttribute('type'))->toBe('timeout');
    expect($errors->item(0)->getAttribute('message'))->toContain('timed out');

    // root-level errors attribute should reflect the transport error too
    expect($doc->documentElement->getAttribute('errors'))->toBe('1');
    // ...and it should NOT be counted as a failure (those are assertion failures)
    expect($doc->documentElement->getAttribute('failures'))->toBe('0');
});

it('emits <testcase> with no failure children for a request that had zero assertions', function (): void {
    $reporter = new JunitXmlReporter();
    $reporter->open(junitSession());

    $reporter->event('request.finished', [
        'index' => 0,
        'request_id' => 'r1',
        'request_name' => 'GET /no-asserts',
        'ok' => true,
        'response_status' => 200,
        'timing_ms' => 10,
        'error_kind' => null,
        'evaluation' => null,
    ]);

    $xml = $reporter->close();
    $doc = parseJunit($xml);
    $cases = $doc->getElementsByTagName('testcase');
    expect($cases->length)->toBe(1);
    expect($cases->item(0)->childNodes->length)->toBe(0);
    expect($doc->documentElement->getAttribute('tests'))->toBe('1');
    expect($doc->documentElement->getAttribute('failures'))->toBe('0');
});

it('escapes XML-unsafe characters in names, reasons, and the CDATA terminator', function (): void {
    $reporter = new JunitXmlReporter();
    $reporter->open(junitSession());

    $reporter->event('request.finished', [
        'index' => 0,
        'request_id' => 'r1',
        'request_name' => 'POST /<weird & name>',
        'ok' => false,
        'response_status' => 400,
        'timing_ms' => 5,
        'error_kind' => null,
        'evaluation' => [
            'passed' => false,
            'outcomes' => [[
                'id' => 'a1',
                'matcher' => 'body',
                'operator' => 'contains',
                'expected' => 'foo',
                'actual' => 'bar',
                'ok' => false,
                // The CDATA terminator ]]> inside the reason must not break the doc.
                'reason' => 'body contains "foo": expected "foo" but body was "]]> ohno"',
            ]],
            'extracted' => [],
        ],
    ]);

    $xml = $reporter->close();
    // Must still parse cleanly even with the embedded ]]> in the reason.
    $doc = parseJunit($xml);

    $case = $doc->getElementsByTagName('testcase')->item(0);
    expect($case->getAttribute('name'))->toBe('POST /<weird & name>');
    $failure = $case->getElementsByTagName('failure')->item(0);
    expect($failure->getAttribute('type'))->toBe('body.contains');
    // textContent should contain the original reason (after our CDATA-safe split, ]]> reassembles when parsed).
    expect($failure->textContent)->toContain(']]>');
});
