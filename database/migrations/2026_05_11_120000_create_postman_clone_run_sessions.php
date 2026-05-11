<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.4.1 — RunSession aggregate. Wraps the N individual `Run` rows produced
 * by a single CollectionRunner invocation so the UI/CI can show totals,
 * pass/fail status, and rebuild the per-request timeline after the fact.
 */
return new class extends Migration
{
    protected $connection = 'postman_clone_storage';

    public function up(): void
    {
        Schema::connection($this->connection)->create('run_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('collection_id');
            $table->string('folder_id')->nullable();
            $table->string('environment_id')->nullable();
            // status lifecycle: pending → running → (passed|failed|aborted).
            $table->string('status', 16)->default('pending');
            $table->integer('total')->default(0);
            $table->integer('passed')->default(0);
            $table->integer('failed')->default(0);
            $table->integer('skipped')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            // summary_json: closed-over snapshot of the reporter payload at
            // session close — useful for the run-report view that arrives in
            // task 3 without re-walking the child Run rows.
            $table->json('summary_json')->nullable();
            $table->timestamps();

            $table->index('created_at');
            $table->index(['collection_id', 'created_at']);
            $table->index('status');
        });

        // Link each existing Run row back to the session it belongs to. Nullable
        // because single-request runs from `POST /api/runs` don't belong to a
        // session — only CollectionRunner-driven runs set this.
        Schema::connection($this->connection)->table('runs', function (Blueprint $table) {
            $table->unsignedBigInteger('run_session_id')->nullable()->after('id');
            $table->index('run_session_id');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('runs', function (Blueprint $table) {
            $table->dropIndex(['run_session_id']);
            $table->dropColumn('run_session_id');
        });
        Schema::connection($this->connection)->dropIfExists('run_sessions');
    }
};
