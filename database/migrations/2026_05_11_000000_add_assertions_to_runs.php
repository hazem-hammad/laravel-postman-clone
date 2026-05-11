<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'postman_clone_storage';

    public function up(): void
    {
        Schema::connection($this->connection)->table('runs', function (Blueprint $table) {
            $table->json('assertions_json')->nullable()->after('error_message');
            $table->json('extracted_json')->nullable()->after('assertions_json');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('runs', function (Blueprint $table) {
            $table->dropColumn(['assertions_json', 'extracted_json']);
        });
    }
};
