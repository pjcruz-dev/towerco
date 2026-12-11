<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('esf_files')) {
            Schema::create('esf_files', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('esf_site_id')->nullable()->constrained('esf_sites')->restrictOnDelete();
                $table->foreignUuid('esf_batch_id')->nullable()->constrained('esf_batches')->restrictOnDelete();
                $table->string('register_code', 16);
                $table->string('sub_code', 32)->nullable();
                $table->unsignedSmallInteger('version');
                $table->string('display_name');
                $table->string('disk', 64);
                $table->string('object_key', 512);
                $table->string('mime', 128);
                $table->unsignedBigInteger('size_bytes');
                $table->char('checksum', 64)->nullable();
                $table->string('scan_state', 32)->default('not_configured');
                $table->uuid('uploaded_by')->nullable();
                $table->timestamps();

                $table->index(['esf_site_id', 'register_code', 'version']);
                $table->index(['esf_batch_id', 'register_code', 'version']);
            });
        }

        if (! Schema::hasTable('esf_upload_intents')) {
            Schema::create('esf_upload_intents', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('token', 80)->unique();
                $table->foreignUuid('esf_site_id')->nullable()->constrained('esf_sites')->restrictOnDelete();
                $table->foreignUuid('esf_batch_id')->nullable()->constrained('esf_batches')->restrictOnDelete();
                $table->string('register_code', 16);
                $table->string('sub_code', 32)->nullable();
                $table->unsignedSmallInteger('version');
                $table->string('display_name');
                $table->string('disk', 64);
                $table->string('object_key', 512);
                $table->unsignedBigInteger('size_bytes');
                $table->uuid('uploaded_by')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();

                $table->index(['esf_site_id', 'register_code']);
                $table->index('esf_batch_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('esf_upload_intents');
        Schema::dropIfExists('esf_files');
    }
};
