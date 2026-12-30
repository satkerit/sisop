<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sop_id')->constrained()->cascadeOnDelete();
            $table->string('version_number', 20);
            $table->longText('content')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->text('changelog')->nullable();
            $table->enum('approval_status', [
                'draft',
                'in_review',
                'approved',
                'rejected',
                'published',
                'archived',
            ])->default('draft');
            $table->date('effective_date')->nullable();
            $table->date('review_due_date')->nullable();
            $table->text('rejection_note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['sop_id', 'version_number'], 'uq_sop_version');
            $table->index('approval_status', 'idx_versions_status');
            $table->index('review_due_date', 'idx_versions_review_due');
            $table->fullText('content', 'idx_sop_content_search');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_versions');
    }
};
