<?php

declare(strict_types=1);

use App\Modules\ESiteFolder\Models\ESiteFolderGapItem;
use App\Modules\ESiteFolder\Models\ESiteFolderRecurringProposal;
use App\Modules\ESiteFolder\Support\ESiteFolderGapCatalog;
use App\Modules\ESiteFolder\Support\ESiteFolderRecurringCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('esf_events')) {
            Schema::create('esf_events', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('esf_site_id')->constrained('esf_sites')->restrictOnDelete();
                $table->string('register_code', 16);
                $table->timestamps();

                $table->unique(['esf_site_id', 'register_code']);
            });
        }

        if (! Schema::hasTable('esf_batches')) {
            Schema::create('esf_batches', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('mno', 32);
                $table->string('reference', 128)->nullable();
                $table->timestamps();

                $table->index('mno');
            });
        }

        if (! Schema::hasTable('esf_batch_sites')) {
            Schema::create('esf_batch_sites', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('esf_batch_id')->constrained('esf_batches')->restrictOnDelete();
                $table->foreignUuid('esf_site_id')->constrained('esf_sites')->restrictOnDelete();
                $table->timestamps();

                $table->unique('esf_site_id');
                $table->index('esf_batch_id');
            });
        }

        if (! Schema::hasTable('esf_remarks')) {
            Schema::create('esf_remarks', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('esf_site_id')->constrained('esf_sites')->restrictOnDelete();
                $table->string('register_code', 16);
                $table->text('body');
                $table->uuid('created_by')->nullable();
                $table->timestamps();

                $table->index(['esf_site_id', 'register_code']);
            });
        }

        if (! Schema::hasTable('esf_gap_items')) {
            Schema::create('esf_gap_items', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('item', 255);
                $table->text('proposed_handling');
                $table->string('folder', 64);
                $table->string('state', 32)->default('to_confirm');
                $table->unsignedSmallInteger('sort_order');
                $table->timestamps();

                $table->unique('sort_order');
            });
        }

        if (! Schema::hasTable('esf_recurring_proposals')) {
            Schema::create('esf_recurring_proposals', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('code', 16)->unique();
                $table->string('name');
                $table->string('library', 32);
                $table->string('frequency', 64);
                $table->string('approval', 32)->default('proposed');
                $table->unsignedSmallInteger('sort_order');
                $table->timestamps();
            });
        }

        $knownGaps = ESiteFolderGapItem::query()->pluck('sort_order')->all();
        $knownGapSet = array_fill_keys($knownGaps, true);
        foreach (ESiteFolderGapCatalog::items() as $row) {
            if (isset($knownGapSet[$row['sort_order']])) {
                continue;
            }
            ESiteFolderGapItem::query()->create([
                ...$row,
                'state' => 'to_confirm',
            ]);
        }

        $knownCodes = array_fill_keys(ESiteFolderRecurringProposal::query()->pluck('code')->all(), true);
        foreach (ESiteFolderRecurringCatalog::items() as $row) {
            if (isset($knownCodes[$row['code']])) {
                continue;
            }
            ESiteFolderRecurringProposal::query()->create([
                ...$row,
                'approval' => 'proposed',
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('esf_recurring_proposals');
        Schema::dropIfExists('esf_gap_items');
        Schema::dropIfExists('esf_remarks');
        Schema::dropIfExists('esf_batch_sites');
        Schema::dropIfExists('esf_batches');
        Schema::dropIfExists('esf_events');
    }
};
