<?php

use HazemHammad\PostmanClone\Services\Running\IterationData;

it('parses CSV with header row into rows of variables', function (): void {
    $csv = "username,password\nalice,pw1\nbob,pw2";
    $rows = IterationData::fromCsv($csv);
    expect($rows)->toEqual([
        ['username' => 'alice', 'password' => 'pw1'],
        ['username' => 'bob', 'password' => 'pw2'],
    ]);
});

it('preserves embedded commas and quotes in CSV values', function (): void {
    // Standard CSV quoting: enclose with ", escape inner " as ""
    $csv = "name,note\n\"Smith, John\",\"He said \"\"hi\"\"\"\nJane,plain";
    $rows = IterationData::fromCsv($csv);
    expect($rows)->toHaveCount(2);
    expect($rows[0])->toEqual(['name' => 'Smith, John', 'note' => 'He said "hi"']);
    expect($rows[1])->toEqual(['name' => 'Jane', 'note' => 'plain']);
});

it('skips empty CSV rows with a warning', function (): void {
    $csv = "username,password\nalice,pw1\n,\nbob,pw2";
    [$rows, $warnings] = IterationData::fromCsvWithWarnings($csv);
    expect($rows)->toHaveCount(2);
    expect($rows[0])->toEqual(['username' => 'alice', 'password' => 'pw1']);
    expect($rows[1])->toEqual(['username' => 'bob', 'password' => 'pw2']);
    expect($warnings)->toContain('Skipped empty row at line 3');
});

it('skips fully-blank lines without erroring', function (): void {
    $csv = "username,password\nalice,pw1\n\nbob,pw2\n";
    [$rows, $warnings] = IterationData::fromCsvWithWarnings($csv);
    expect($rows)->toHaveCount(2);
    expect($warnings)->not->toBeEmpty();
});

it('handles CRLF line endings transparently', function (): void {
    $csv = "username,password\r\nalice,pw1\r\nbob,pw2\r\n";
    $rows = IterationData::fromCsv($csv);
    expect($rows)->toHaveCount(2);
    expect($rows[1])->toEqual(['username' => 'bob', 'password' => 'pw2']);
});

it('parses JSON array of objects', function (): void {
    $json = '[{"username":"alice","password":"pw1"},{"username":"bob","password":"pw2"}]';
    $rows = IterationData::fromJson($json);
    expect($rows)->toHaveCount(2);
    expect($rows[0])->toEqual(['username' => 'alice', 'password' => 'pw1']);
});

it('throws on malformed JSON', function (): void {
    IterationData::fromJson('{not json');
})->throws(InvalidArgumentException::class, 'invalid JSON');

it('throws on JSON whose root is not an array', function (): void {
    IterationData::fromJson('{"username":"alice"}');
})->throws(InvalidArgumentException::class, 'must be an array of objects');

it('throws when a JSON entry is not an object', function (): void {
    IterationData::fromJson('[{"u":"a"},"oops"]');
})->throws(InvalidArgumentException::class, 'must be a JSON object');

it('fromFile dispatches by extension (csv)', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'pcdata') . '.csv';
    file_put_contents($path, "k,v\na,1\nb,2\n");
    try {
        $rows = IterationData::fromFile($path);
        expect($rows)->toEqual([
            ['k' => 'a', 'v' => '1'],
            ['k' => 'b', 'v' => '2'],
        ]);
    } finally {
        @unlink($path);
    }
});

it('fromFile dispatches by extension (json)', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'pcdata') . '.json';
    file_put_contents($path, '[{"k":"a","v":1},{"k":"b","v":2}]');
    try {
        $rows = IterationData::fromFile($path);
        expect($rows)->toHaveCount(2);
        expect($rows[0]['k'])->toBe('a');
        expect($rows[0]['v'])->toBe(1);
    } finally {
        @unlink($path);
    }
});

it('fromFile rejects unknown extensions', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'pcdata') . '.txt';
    file_put_contents($path, 'k,v\na,1');
    try {
        IterationData::fromFile($path);
    } finally {
        @unlink($path);
    }
})->throws(InvalidArgumentException::class, 'unsupported extension');

it('fromFile errors when the file is missing', function (): void {
    IterationData::fromFile(sys_get_temp_dir() . '/does-not-exist-' . uniqid() . '.csv');
})->throws(InvalidArgumentException::class, 'not found');
