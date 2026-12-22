<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('esf_restricted_access_requests')) {
            return;
        }

        Schema::create('esf_restricted_access_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('esf_site_id')->nullable()->constrained('esf_sites')->restrictOnDelete();
            $table->foreignUuid('esf_batch_id')->nullable()->constrained('esf_batches')->restrictOnDelete();
            $table->uuid('requester_id');
            $table->string('status', 16);
            $table->string('reason', 500)->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['requester_id', 'esf_site_id', 'status'], 'esf_restricted_access_site_requester');
            $table->index(['requester_id', 'esf_batch_id', 'status'], 'esf_restricted_access_batch_requester');
            $table->index(['status', 'created_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esf_restricted_access_requests');
    }
};
