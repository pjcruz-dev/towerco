<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('esf_sites')) {
            if (Schema::hasColumn('esf_sites', 'anchor_site_id')) {
                return;
            }

            Schema::drop('esf_sites');
        }

        Schema::create('esf_sites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('anchor_site_id', 128)->unique();
            $table->string('tco_site_id', 128)->nullable();
            $table->string('mno', 32);
            $table->string('region', 16);
            $table->string('territory', 64)->nullable();
            $table->string('site_type', 32)->nullable();
            $table->string('city', 128)->nullable();
            $table->string('search_ring', 128)->nullable();
            $table->string('status', 32)->default('WIP');
            $table->unsignedTinyInteger('current_milestone')->nullable();
            $table->date('last_step_date')->nullable();
            $table->string('lessor_type', 32)->nullable();
            $table->boolean('within_hoa')->nullable();
            $table->boolean('community_info')->nullable();
            $table->boolean('neighbor_consent')->nullable();
            $table->boolean('flood_cert')->nullable();
            $table->boolean('caap')->nullable();
            $table->boolean('denr')->nullable();
            $table->boolean('dc_power')->nullable();
            $table->uuid('site_id')->nullable();
            $table->uuid('rollout_program_id')->nullable();
            $table->timestamps();

            $table->index('site_id');
            $table->index('rollout_program_id');

            $table->index('tco_site_id');
            $table->index('mno');
            $table->index('region');
            $table->index('territory');
            $table->index('status');
            $table->index('last_step_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esf_sites');
    }
};
