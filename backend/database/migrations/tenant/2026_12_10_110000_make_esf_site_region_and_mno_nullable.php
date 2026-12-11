<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('esf_sites')) {
            return;
        }

        Schema::table('esf_sites', function (Blueprint $table): void {
            $table->string('mno', 32)->nullable()->change();
            $table->string('region', 16)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('esf_sites')) {
            return;
        }

        Schema::table('esf_sites', function (Blueprint $table): void {
            $table->string('mno', 32)->nullable(false)->change();
            $table->string('region', 16)->nullable(false)->change();
        });
    }
};
