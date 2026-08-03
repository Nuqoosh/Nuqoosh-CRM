<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_template_id')->constrained('document_templates')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('name');
            $table->string('type', 100);
            $table->string('category', 100)->nullable();
            $table->string('sub_category', 100)->nullable();
            $table->longText('content');
            $table->string('status', 30)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['document_template_id', 'version'], 'template_version_unique');
            $table->index(['company_id', 'created_at']);
        });

        $now = now();
        DB::table('document_templates')->orderBy('id')->chunkById(100, function ($templates) use ($now) {
            $rows = [];
            foreach ($templates as $template) {
                $rows[] = [
                    'document_template_id' => $template->id,
                    'company_id' => $template->company_id,
                    'version' => $template->version ?? 1,
                    'name' => $template->name,
                    'type' => $template->type,
                    'category' => $template->category,
                    'sub_category' => $template->sub_category,
                    'content' => $template->content,
                    'status' => $template->status ?? ($template->is_active ? 'published' : 'draft'),
                    'created_by' => $template->created_by ?? null,
                    'created_at' => $template->updated_at ?? $now,
                    'updated_at' => $template->updated_at ?? $now,
                ];
            }
            if ($rows) DB::table('document_template_versions')->insertOrIgnore($rows);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_template_versions');
    }
};
