<?php

namespace HazemHammad\PostmanClone\Services\Storage;

/**
 * v0.7.3 — read chunks from a streamed response body file.
 *
 * `RequestExecutor` spills large response bodies to disk under
 * `storage/postman-clone/response-bodies/<uniqid>.bin` when they exceed
 * the in-memory cap; the SPA paginates through that file via
 * `GET /api/runs/{id}/body?offset&length` — this helper is the read
 * side. It keeps the controller free of `fopen/fseek/fread` bookkeeping
 * and gives tests a seam to swap in fixture files.
 */
class ResponseBodyStreamer
{
    /**
     * Read `$length` bytes from `$path` starting at `$offset`. Returns
     * `null` when the file is missing. `offset` past EOF returns an
     * empty string with `eof: true` rather than throwing — the controller
     * surfaces it as a normal end-of-stream so the SPA can stop polling.
     *
     * @return array{content:string,offset:int,length:int,total_bytes:int,eof:bool}|null
     */
    public function read(string $path, int $offset, int $length): ?array
    {
        if (! is_file($path)) {
            return null;
        }
        $offset = max(0, $offset);
        $length = max(0, min($length, 8 * 1024 * 1024));

        $total = (int) filesize($path);
        if ($offset >= $total) {
            return [
                'content' => '',
                'offset' => $offset,
                'length' => 0,
                'total_bytes' => $total,
                'eof' => true,
            ];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        try {
            if (fseek($handle, $offset) !== 0) {
                return null;
            }
            $content = $length > 0 ? (string) fread($handle, $length) : '';
        } finally {
            fclose($handle);
        }

        $bytesRead = strlen($content);
        return [
            'content' => $content,
            'offset' => $offset,
            'length' => $bytesRead,
            'total_bytes' => $total,
            'eof' => ($offset + $bytesRead) >= $total,
        ];
    }
}
