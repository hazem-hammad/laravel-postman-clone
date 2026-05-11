<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.5.5 — flag for runs synthesised by the bundle importer.
 *
 * Imported runs are read-only in the UI: history shows them, the
 * permalink view renders them, but the runner never picks them as a
 * "current" record and tabs that "Replay" the imported request are
 * fresh editables, not edits of the imported row. Keeping this as a
 * first-class column (rather than smuggling a flag inside
 * `request_payload_json`) means `WHERE is_imported = 1` is indexable
 * and the SPA can filter without parsing each JSON blob.
 */
return new class extends Migration
{
    protected $connection = 'postman_clone_storage';

    public function up(): void
    {
        Schema::connection($this->connection)->table('runs', function (Blueprint $table) {
            $table->boolean('is_imported')->default(false)->after('error_message');
            $table->index('is_imported');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('runs', function (Blueprint $table) {
            $table->dropIndex(['is_imported']);
            $table->dropColumn('is_imported');
        });
    }
};
