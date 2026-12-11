<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('esf_site_requirements')) {
            if (Schema::hasColumn('esf_site_requirements', 'register_code')) {
                return;
            }

            Schema::drop('esf_site_requirements');
        }

        Schema::create('esf_site_requirements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('esf_site_id')->constrained('esf_sites')->restrictOnDelete();
            $table->string('register_code', 16);
            $table->string('status', 32);
            $table->text('na_reason')->nullable();
            $table->timestamps();

            $table->unique(['esf_site_id', 'register_code']);
            $table->index(['esf_site_id', 'status', 'register_code']);
            $table->index('register_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esf_site_requirements');
    }
};
