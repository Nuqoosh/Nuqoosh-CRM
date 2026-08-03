<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('password')->index();
            }
            if (!Schema::hasColumn('users', 'last_login_at')) {
                $table->timestamp('last_login_at')->nullable()->after('remember_token');
            }
            if (!Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('companies', function (Blueprint $table) {
            if (!Schema::hasColumn('companies', 'currency')) {
                $table->string('currency', 3)->default('AED')->after('country');
            }
            if (!Schema::hasColumn('companies', 'timezone')) {
                $table->string('timezone')->default('Asia/Dubai')->after('currency');
            }
            if (!Schema::hasColumn('companies', 'document_prefix')) {
                $table->string('document_prefix', 12)->nullable()->after('timezone');
            }
            if (!Schema::hasColumn('companies', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('clients', function (Blueprint $table) {
            if (!Schema::hasColumn('clients', 'status')) {
                $table->string('status', 30)->default('active')->after('is_active')->index();
            }
            if (!Schema::hasColumn('clients', 'source')) {
                $table->string('source', 100)->nullable()->after('status');
            }
            if (!Schema::hasColumn('clients', 'tags')) {
                $table->json('tags')->nullable()->after('source');
            }
            if (!Schema::hasColumn('clients', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('company_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('clients', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('document_templates', function (Blueprint $table) {
            if (!Schema::hasColumn('document_templates', 'status')) {
                $table->string('status', 30)->default('published')->after('is_active')->index();
            }
            if (!Schema::hasColumn('document_templates', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('status');
            }
            if (!Schema::hasColumn('document_templates', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('company_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('document_templates', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('version');
            }
            if (!Schema::hasColumn('document_templates', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('documents', function (Blueprint $table) {
            if (!Schema::hasColumn('documents', 'status')) {
                $table->string('status', 30)->default('generated')->after('amount')->index();
            }
            if (!Schema::hasColumn('documents', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('documents', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
            if (!Schema::hasColumn('documents', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('approved_at');
            }
            if (!Schema::hasColumn('documents', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            if (!Schema::hasColumn('activities', 'subject_type')) {
                $table->string('subject_type')->nullable()->after('description');
            }
            if (!Schema::hasColumn('activities', 'subject_id')) {
                $table->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
            }
            if (!Schema::hasColumn('activities', 'old_values')) {
                $table->json('old_values')->nullable()->after('subject_id');
            }
            if (!Schema::hasColumn('activities', 'new_values')) {
                $table->json('new_values')->nullable()->after('old_values');
            }
            if (!Schema::hasColumn('activities', 'ip_address')) {
                $table->string('ip_address', 45)->nullable()->after('new_values');
            }
            if (!Schema::hasColumn('activities', 'user_agent')) {
                $table->string('user_agent', 500)->nullable()->after('ip_address');
            }
        });
    }

    public function down(): void
    {
        // This is an additive compatibility migration. A destructive down()
        // is intentionally omitted to protect production CRM data.
    }
};
