import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { parseCurl } from './parse-curl';

const here = path.dirname(fileURLToPath(import.meta.url));
const fixturePath = path.join(here, '__fixtures__', 'curl-examples.txt');

describe('parseCurl — method', () => {
  it('defaults to GET when no method flag is given', () => {
    const r = parseCurl('curl https://api.example.com/x');
    expect(r.method).toBe('GET');
    expect(r.url).toBe('https://api.example.com/x');
  });

  it('reads -X', () => {
    expect(parseCurl('curl -X PUT https://api/x').method).toBe('PUT');
  });

  it('reads --request', () => {
    expect(parseCurl('curl --request DELETE https://api/x').method).toBe('DELETE');
  });

  it('uppercases lowercase methods', () => {
    expect(parseCurl('curl -X post https://api/x').method).toBe('POST');
  });
});

describe('parseCurl — headers', () => {
  it('parses a single -H header', () => {
    const r = parseCurl('curl -H "X-Foo: bar" https://api.example.com/x');
    expect(r.headers).toEqual([{ key: 'X-Foo', value: 'bar' }]);
  });

  it('parses multiple headers and preserves order', () => {
    const r = parseCurl('curl -H "A: 1" -H "B: 2" -H "C: 3" https://api/x');
    expect(r.headers).toEqual([
      { key: 'A', value: '1' },
      { key: 'B', value: '2' },
      { key: 'C', value: '3' },
    ]);
  });

  it('splits header on the first colon only (preserves colons in values)', () => {
    const r = parseCurl('curl -H "X-Trace: 00-aa:bb:cc-01" https://api/x');
    expect(r.headers).toEqual([{ key: 'X-Trace', value: '00-aa:bb:cc-01' }]);
  });

  it('accepts --header long form', () => {
    const r = parseCurl('curl --header "X-Y: z" https://api/x');
    expect(r.headers).toEqual([{ key: 'X-Y', value: 'z' }]);
  });

  it('preserves whitespace inside quoted header values', () => {
    const r = parseCurl('curl -H "X-Multi: a b c   d" https://api/x');
    expect(r.headers).toEqual([{ key: 'X-Multi', value: 'a b c   d' }]);
  });
});

describe('parseCurl — body', () => {
  it('parses POST with --data raw body', () => {
    const r = parseCurl(`curl -X POST --data '{"id":1}' https://api/x`);
    expect(r.method).toBe('POST');
    expect(r.body_mode).toBe('raw');
    expect(r.body).toBe('{"id":1}');
  });

  it('infers POST when -d is given without -X', () => {
    const r = parseCurl(`curl -d '{"a":1}' https://api/x`);
    expect(r.method).toBe('POST');
    expect(r.body).toBe('{"a":1}');
  });

  it('handles backslash-escaped double quotes inside a double-quoted body', () => {
    const r = parseCurl(`curl -X POST -d "{\\"a\\":1}" https://api/x`);
    expect(r.body).toBe('{"a":1}');
  });

  it('parses --data-raw same as --data', () => {
    const r = parseCurl(`curl --data-raw 'hello' https://api/x`);
    expect(r.body_mode).toBe('raw');
    expect(r.body).toBe('hello');
  });

  it('parses --data-urlencode pairs as urlencoded body rows', () => {
    const r = parseCurl(
      `curl --data-urlencode "name=Ada Lovelace" --data-urlencode "lang=en-US" https://api/x`
    );
    expect(r.body_mode).toBe('urlencoded');
    expect(r.body).toEqual([
      { key: 'name', value: 'Ada Lovelace' },
      { key: 'lang', value: 'en-US' },
    ]);
  });

  it('parses --data-binary @/path as binary body', () => {
    const r = parseCurl('curl --data-binary @/tmp/upload.bin https://api/x');
    expect(r.body_mode).toBe('binary');
    expect(r.body).toBe('/tmp/upload.bin');
    expect(r.method).toBe('POST');
  });

  it('parses -F text rows as form-data', () => {
    const r = parseCurl('curl -F "title=hello" https://api/x');
    expect(r.body_mode).toBe('form-data');
    expect(r.body).toEqual([
      { key: 'title', value: 'hello', type: 'text' },
    ]);
  });

  it('parses -F @path as form-data file row', () => {
    const r = parseCurl('curl -F "avatar=@/tmp/me.png" https://api/x');
    expect(r.body_mode).toBe('form-data');
    expect(r.body).toEqual([
      { key: 'avatar', value: '/tmp/me.png', type: 'file' },
    ]);
  });

  it('parses mixed -F text + file rows', () => {
    const r = parseCurl('curl -F "title=hi" -F "avatar=@/tmp/me.png" https://api/x');
    expect(r.body).toEqual([
      { key: 'title', value: 'hi', type: 'text' },
      { key: 'avatar', value: '/tmp/me.png', type: 'file' },
    ]);
  });
});

describe('parseCurl — auth', () => {
  it('parses -u user:pass as basic auth', () => {
    const r = parseCurl('curl -u alice:s3cret https://api/x');
    expect(r.auth).toEqual({ type: 'basic', username: 'alice', password: 's3cret' });
  });

  it('preserves special chars in password (split on first colon only)', () => {
    const r = parseCurl('curl --user alice:p@ss:w/ord https://api/x');
    expect(r.auth).toEqual({
      type: 'basic',
      username: 'alice',
      password: 'p@ss:w/ord',
    });
  });
});

describe('parseCurl — query string params', () => {
  it('extracts ?key=value pairs into params and strips them from url', () => {
    const r = parseCurl('curl https://api.example.com/search?q=hello&page=2');
    expect(r.url).toBe('https://api.example.com/search');
    expect(r.params).toEqual([
      { key: 'q', value: 'hello' },
      { key: 'page', value: '2' },
    ]);
  });

  it('preserves duplicate keys in order', () => {
    const r = parseCurl('curl https://api.example.com/x?tag=a&tag=b');
    expect(r.params).toEqual([
      { key: 'tag', value: 'a' },
      { key: 'tag', value: 'b' },
    ]);
  });
});

describe('parseCurl — warnings', () => {
  it('records -k as a warning, does not crash', () => {
    const r = parseCurl('curl -k https://self-signed/x');
    expect(r.warnings.length).toBeGreaterThan(0);
    expect(r.url).toBe('https://self-signed/x');
  });

  it('records -L as a warning', () => {
    const r = parseCurl('curl -L https://r/x');
    expect(r.warnings.some((w) => w.includes('-L') || w.toLowerCase().includes('location'))).toBe(true);
  });

  it('records unknown long flags as warnings', () => {
    const r = parseCurl('curl --some-unknown-flag value https://api/x');
    expect(r.warnings.length).toBeGreaterThan(0);
    expect(r.url).toBe('https://api/x');
  });
});

describe('parseCurl — tokenizer edge cases', () => {
  it('handles single-quoted strings with whitespace', () => {
    const r = parseCurl(`curl 'https://api.example.com/path with space/x'`);
    expect(r.url).toBe('https://api.example.com/path with space/x');
  });

  it('handles backslash line continuation', () => {
    const r = parseCurl(
      'curl -X POST \\\n  -H "Content-Type: application/json" \\\n  -d \'{"a":1}\' \\\n  https://api/x'
    );
    expect(r.method).toBe('POST');
    expect(r.headers).toEqual([{ key: 'Content-Type', value: 'application/json' }]);
    expect(r.body).toBe('{"a":1}');
    expect(r.url).toBe('https://api/x');
  });

  it('strips a leading $ shell prompt prefix', () => {
    const r = parseCurl('$ curl https://api/x');
    expect(r.url).toBe('https://api/x');
  });

  it('accepts plain input without "curl" prefix gracefully', () => {
    // Defensive — if user pastes "curl" alone or trimmed, don't crash.
    const r = parseCurl('curl');
    expect(r.url).toBe('');
    expect(r.method).toBe('GET');
  });
});

describe('parseCurl — fixture sweep', () => {
  const lines = readFileSync(fixturePath, 'utf8')
    .split('\n')
    .map((l) => l.trim())
    .filter((l) => l && !l.startsWith('#'));

  it('loads at least 30 fixtures', () => {
    expect(lines.length).toBeGreaterThanOrEqual(30);
  });

  it.each(lines)('parses fixture without throwing: %s', (line) => {
    const r = parseCurl(line);
    expect(typeof r.method).toBe('string');
    expect(r.method.length).toBeGreaterThan(0);
    expect(typeof r.url).toBe('string');
    // Every fixture has a URL (no `curl` alone in this set).
    expect(r.url.length).toBeGreaterThan(0);
  });
});
