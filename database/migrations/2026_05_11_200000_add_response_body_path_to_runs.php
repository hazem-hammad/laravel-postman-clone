<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.7.3 — response streaming for large bodies.
 *
 * When the upstream response exceeds the in-memory cap (default 5 MB),
 * `RequestExecutor` writes the body to a file under
 * `storage/postman-clone/response-bodies/` and stores the absolute path
 * here. `response_body` stays null for streamed rows. The SPA detects
 * the situation via `result.body_streamed === true` and paginates
 * through `GET /api/runs/{id}/body?offset&length`.
 */
return new class extends Migration
{
    protected $connection = 'postman_clone_storage';

    public function up(): void
    {
        Schema::connection($this->connection)->table('runs', function (Blueprint $table) {
            $table->string('response_body_path', 1024)->nullable()->after('response_body');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('runs', function (Blueprint $table) {
            $table->dropColumn('response_body_path');
        });
    }
};
