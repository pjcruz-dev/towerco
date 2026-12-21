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
            return;
        }

        $hasIndex = collect(Schema::getIndexes('esf_files'))
            ->contains(fn (array $index): bool => ($index['name'] ?? '') === 'esf_files_created_at_index');

        if ($hasIndex) {
            return;
        }

        Schema::table('esf_files', function (Blueprint $table): void {
            $table->index('created_at', 'esf_files_created_at_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('esf_files')) {
            return;
        }

        $hasIndex = collect(Schema::getIndexes('esf_files'))
            ->contains(fn (array $index): bool => ($index['name'] ?? '') === 'esf_files_created_at_index');

        if (! $hasIndex) {
            return;
        }

        Schema::table('esf_files', function (Blueprint $table): void {
            $table->dropIndex('esf_files_created_at_index');
        });
    }
};
