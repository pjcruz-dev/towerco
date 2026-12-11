<?php

declare(strict_types=1);

use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSetting;
use App\Modules\ESiteFolder\Support\ESiteFolderRegisterCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('esf_register_items')) {
            Schema::create('esf_register_items', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('code', 16)->unique();
                $table->string('name');
                $table->string('gate', 16);
                $table->unsignedTinyInteger('milestone');
                $table->string('milestone_label', 120);
                $table->string('applies_to', 80);
                $table->string('uploaded_by_role', 64);
                $table->string('verified_by_role', 80);
                $table->string('library', 32);
                $table->string('sub_codes', 255)->nullable();
                $table->boolean('subcodes_proposed')->default(false);
                $table->string('wbs', 16);
                $table->text('notes')->nullable();
                $table->string('file_name_rule', 80);
                $table->string('scope', 16);
                $table->unsignedSmallInteger('sort_order');
                $table->timestamps();

                $table->index('scope');
                $table->index('library');
                $table->index('milestone');
            });
        }

        if (! Schema::hasTable('esf_settings')) {
            Schema::create('esf_settings', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->boolean('singleton')->default(true);
                $table->unsignedInteger('max_size_kb')->nullable();
                $table->string('batch_reference', 128)->nullable();
                $table->timestamps();

                $table->unique('singleton');
            });
        }

        $existing = ESiteFolderRegisterItem::query()->pluck('code')->all();
        $known = array_fill_keys($existing, true);

        foreach (ESiteFolderRegisterCatalog::items() as $row) {
            if (isset($known[$row['code']])) {
                continue;
            }

            ESiteFolderRegisterItem::query()->create($row);
        }

        if (! ESiteFolderSetting::query()->where('singleton', true)->exists()) {
            ESiteFolderSetting::query()->create([
                'singleton' => true,
                'max_size_kb' => null,
                'batch_reference' => null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('esf_settings');
        Schema::dropIfExists('esf_register_items');
    }
};
