<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('sop_categories')->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('sop_code', 50)->unique();
            $table->string('title', 255);
            $table->text('description')->nullable();
            // FK ke sop_versions ditambahkan pada migration berikutnya (circular FK).
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->boolean('requires_acknowledgement')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->fullText(['sop_code', 'title'], 'idx_sop_search');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sops');
    }
};
