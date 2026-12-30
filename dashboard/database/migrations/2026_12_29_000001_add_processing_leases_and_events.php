<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('file_processings', function (Blueprint $table) {
            $table->unsignedBigInteger('expected_bytes')->nullable();
            $table->unsignedBigInteger('bytes_read')->default(0);
            $table->char('worker_id', 32)->nullable();
            $table->unsignedTinyInteger('workers')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->unsignedInteger('attempts')->default(0);
        });

        Schema::create('processing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_processing_id')->constrained()->cascadeOnDelete();
            $table->string('event');
            $table->string('message');
            $table->timestamp('created_at');
            $table->index(['file_processing_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_events');
        Schema::table('file_processings', function (Blueprint $table) {
            $table->dropColumn(['expected_bytes', 'bytes_read', 'worker_id', 'workers', 'lease_until', 'attempts']);
        });
    }
};
