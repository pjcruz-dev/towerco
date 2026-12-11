<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('esf_audit_events')) {
            return;
        }

        Schema::create('esf_audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('action', 64);
            $table->foreignUuid('esf_site_id')->nullable()->constrained('esf_sites')->restrictOnDelete();
            $table->foreignUuid('esf_batch_id')->nullable()->constrained('esf_batches')->restrictOnDelete();
            $table->string('register_code', 16)->nullable();
            $table->uuid('actor_id')->nullable();
            $table->string('detail', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['action', 'created_at']);
            $table->index(['esf_site_id', 'register_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esf_audit_events');
    }
};
