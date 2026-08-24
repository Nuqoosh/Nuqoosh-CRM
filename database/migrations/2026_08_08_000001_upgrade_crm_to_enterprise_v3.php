<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'phone')) $table->string('phone', 40)->nullable()->after('email');
            if (!Schema::hasColumn('users', 'designation')) $table->string('designation', 120)->nullable()->after('phone');
            if (!Schema::hasColumn('users', 'department')) $table->string('department', 120)->nullable()->after('designation')->index();
            if (!Schema::hasColumn('users', 'avatar_path')) $table->string('avatar_path')->nullable()->after('department');
        });

        if (!Schema::hasTable('role_profiles')) {
            Schema::create('role_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('role_id')->unique();
                $table->string('display_name', 120);
                $table->text('description')->nullable();
                $table->boolean('is_system')->default(false)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('projects')) {
            Schema::create('projects', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('project_manager_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('code', 40)->nullable();
                $table->string('name');
                $table->text('description')->nullable();
                $table->enum('status', ['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'])->default('planning')->index();
                $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium')->index();
                $table->unsignedTinyInteger('progress')->default(0);
                $table->date('start_date')->nullable();
                $table->date('due_date')->nullable()->index();
                $table->date('completed_date')->nullable();
                $table->decimal('budget', 14, 2)->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->unique(['company_id', 'code']);
                $table->index(['company_id', 'status', 'due_date']);
                $table->index(['project_manager_id', 'status']);
            });
        }

        if (!Schema::hasTable('project_user')) {
            Schema::create('project_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('project_role', 100)->nullable();
                $table->boolean('can_manage')->default(false);
                $table->timestamp('joined_at')->nullable();
                $table->timestamps();
                $table->unique(['project_id', 'user_id']);
                $table->index(['user_id', 'project_id']);
            });
        }

        Schema::table('tasks', function (Blueprint $table) {
            if (!Schema::hasColumn('tasks', 'project_id')) {
                $table->foreignId('project_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            }
            if (!Schema::hasColumn('tasks', 'priority')) {
                $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium')->after('status')->index();
            }
            if (!Schema::hasColumn('tasks', 'start_date')) {
                $table->date('start_date')->nullable()->after('priority');
            }
            if (!Schema::hasColumn('tasks', 'updated_by')) {
                $table->foreignId('updated_by')->nullable()->after('assigned_by')->constrained('users')->nullOnDelete();
            }
        });

        // Expand task status values without destroying production rows.
        try {
            DB::statement("ALTER TABLE tasks MODIFY status ENUM('pending','in_progress','review','blocked','completed','cancelled') NOT NULL DEFAULT 'pending'");
        } catch (Throwable $e) {
            // SQLite/test environments do not support MySQL ENUM ALTER syntax.
        }

        if (!Schema::hasTable('task_comments')) {
            Schema::create('task_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->text('comment');
                $table->timestamps();
                $table->index(['task_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('task_attachments')) {
            Schema::create('task_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained()->cascadeOnDelete();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('original_name');
                $table->string('path');
                $table->string('mime_type', 150)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->timestamps();
                $table->index(['task_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('meetings')) {
            Schema::create('meetings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title');
                $table->text('agenda')->nullable();
                $table->dateTime('starts_at')->index();
                $table->dateTime('ends_at')->nullable();
                $table->string('location')->nullable();
                $table->string('meeting_url')->nullable();
                $table->enum('status', ['scheduled', 'completed', 'cancelled'])->default('scheduled')->index();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['company_id', 'starts_at']);
            });
        }

        if (!Schema::hasTable('meeting_user')) {
            Schema::create('meeting_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('attendance_status', 30)->default('invited');
                $table->timestamps();
                $table->unique(['meeting_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('follow_ups')) {
            Schema::create('follow_ups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('subject');
                $table->text('details')->nullable();
                $table->dateTime('due_at')->nullable()->index();
                $table->enum('status', ['open', 'in_progress', 'completed', 'cancelled'])->default('open')->index();
                $table->text('outcome')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
                $table->index(['company_id', 'status', 'due_at']);
                $table->index(['assigned_to', 'status']);
            });
        }

        if (!Schema::hasTable('customer_requests')) {
            Schema::create('customer_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('subject');
                $table->text('details')->nullable();
                $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium');
                $table->enum('status', ['new', 'in_progress', 'waiting', 'resolved', 'closed'])->default('new')->index();
                $table->dateTime('follow_up_at')->nullable()->index();
                $table->timestamps();
                $table->index(['company_id', 'status']);
            });
        }

        if (!Schema::hasTable('crm_notifications')) {
            Schema::create('crm_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
                $table->string('type', 80)->index();
                $table->string('title');
                $table->text('message')->nullable();
                $table->string('action_url')->nullable();
                $table->json('data')->nullable();
                $table->timestamp('read_at')->nullable()->index();
                $table->timestamps();
                $table->index(['user_id', 'read_at', 'created_at']);
            });
        }

        Schema::table('documents', function (Blueprint $table) {
            if (!Schema::hasColumn('documents', 'document_type')) {
                $table->string('document_type', 30)->default('document')->after('status')->index();
            }
            if (!Schema::hasColumn('documents', 'title')) {
                $table->string('title')->nullable()->after('document_type');
            }
            if (!Schema::hasColumn('documents', 'effective_from')) {
                $table->date('effective_from')->nullable()->after('title');
            }
            if (!Schema::hasColumn('documents', 'effective_until')) {
                $table->date('effective_until')->nullable()->after('effective_from')->index();
            }
        });


        // Preserve historical confidentiality: reclassify existing contract/NDA documents.
        try {
            DB::statement("UPDATE documents d JOIN document_templates t ON t.id = d.document_template_id SET d.document_type = 'contract', d.title = COALESCE(d.title, t.name) WHERE LOWER(COALESCE(t.category,'')) LIKE '%contract%' OR LOWER(COALESCE(t.category,'')) IN ('nda','mnda') OR LOWER(COALESCE(t.type,'')) LIKE '%contract%'");
        } catch (Throwable $e) {
            // Test databases may not support MySQL JOIN UPDATE; runtime access rules still detect contract templates.
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: V3 is a production-safe additive upgrade.
    }
};
