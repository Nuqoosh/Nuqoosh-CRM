<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->index(['company_id', 'status', 'created_at'], 'clients_company_status_created_idx');
        });
        Schema::table('document_templates', function (Blueprint $table) {
            $table->index(['company_id', 'status', 'created_at'], 'templates_company_status_created_idx');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->index(['company_id', 'status', 'created_at'], 'documents_company_status_created_idx');
            $table->index(['company_id', 'client_id'], 'documents_company_client_idx');
            $table->index(['company_id', 'contract_number'], 'documents_company_contract_idx');
        });
        Schema::table('activities', function (Blueprint $table) {
            $table->index(['company_id', 'created_at'], 'activities_company_created_idx');
            $table->index(['company_id', 'action'], 'activities_company_action_idx');
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropIndex('clients_company_status_created_idx'));
        Schema::table('document_templates', fn (Blueprint $table) => $table->dropIndex('templates_company_status_created_idx'));
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex('documents_company_status_created_idx');
            $table->dropIndex('documents_company_client_idx');
            $table->dropIndex('documents_company_contract_idx');
        });
        Schema::table('activities', function (Blueprint $table) {
            $table->dropIndex('activities_company_created_idx');
            $table->dropIndex('activities_company_action_idx');
        });
    }
};
