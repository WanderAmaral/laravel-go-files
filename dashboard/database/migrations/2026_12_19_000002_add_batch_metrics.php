<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('file_processings', function (Blueprint $table) {
            $table->uuid('batch_id')->nullable()->index();
            $table->unsignedBigInteger('batch_start_ms')->nullable();
            $table->unsignedBigInteger('reported_ms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('file_processings', function (Blueprint $table) {
            $table->dropIndex(['batch_id']);
            $table->dropColumn(['batch_id', 'batch_start_ms', 'reported_ms']);
        });
    }
};
