<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('client_id')->nullable()->constrained('oauth_clients')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('scopes');
            $table->string('conversation_id', 36)->nullable();
            $table->string('status');
            $table->text('input');
            $table->text('output')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('tool_approvals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('agent_run_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('tool_call_id')->nullable();
            $table->foreignUuid('client_id')->nullable()->constrained('oauth_clients')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('scopes');
            $table->string('tool');
            $table->jsonb('arguments');
            $table->text('reason')->nullable();
            $table->string('status');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->text('result')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'created_at']);
            $table->unique(['agent_run_id', 'tool_call_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_approvals');
        Schema::dropIfExists('agent_runs');
    }
};
