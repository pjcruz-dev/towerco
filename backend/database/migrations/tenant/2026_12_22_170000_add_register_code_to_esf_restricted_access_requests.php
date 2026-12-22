<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('esf_restricted_access_requests')) {
            return;
        }

        if (! Schema::hasColumn('esf_restricted_access_requests', 'register_code')) {
            Schema::table('esf_restricted_access_requests', function (Blueprint $table): void {
                $table->string('register_code', 16)->nullable()->after('esf_batch_id');
            });
        }

        $indexes = collect(Schema::getIndexes('esf_restricted_access_requests'))
            ->pluck('name')
            ->all();

        Schema::table('esf_restricted_access_requests', function (Blueprint $table) use ($indexes): void {
            if (! in_array('esf_restricted_access_site_code_requester', $indexes, true)) {
                $table->index(
                    ['requester_id', 'esf_site_id', 'register_code', 'status'],
                    'esf_restricted_access_site_code_requester',
                );
            }
            if (! in_array('esf_restricted_access_batch_code_requester', $indexes, true)) {
                $table->index(
                    ['requester_id', 'esf_batch_id', 'register_code', 'status'],
                    'esf_restricted_access_batch_code_requester',
                );
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('esf_restricted_access_requests')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('esf_restricted_access_requests'))
            ->pluck('name')
            ->all();

        Schema::table('esf_restricted_access_requests', function (Blueprint $table) use ($indexes): void {
            if (in_array('esf_restricted_access_site_code_requester', $indexes, true)) {
                $table->dropIndex('esf_restricted_access_site_code_requester');
            }
            if (in_array('esf_restricted_access_batch_code_requester', $indexes, true)) {
                $table->dropIndex('esf_restricted_access_batch_code_requester');
            }
            if (Schema::hasColumn('esf_restricted_access_requests', 'register_code')) {
                $table->dropColumn('register_code');
            }
        });
    }
};
