<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('transactions', 'type')) {
            Schema::table('transactions', function (Blueprint $table) {
                foreach (['account_id', 'destination_account_id'] as $column) {
                    $legacyIndex = "transactions_{$column}_type_index";
                    if (Schema::hasIndex('transactions', $legacyIndex)) {
                        $table->dropIndex($legacyIndex);
                    }
                    if (! Schema::hasIndex('transactions', [$column])) {
                        $table->index($column);
                    }
                }

                $table->dropColumn('type');
            });
        }
    }

    /**
     * Restore only the nullable column, not the discarded classifications.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('transactions', 'type')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('type')->nullable();
            });
        }
    }
};
