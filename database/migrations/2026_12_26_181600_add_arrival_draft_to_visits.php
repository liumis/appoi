<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->timestamp('arrival_prepared_at')->nullable()->after('espbi_encounter_ref');
            $table->string('arrival_help_type')->nullable()->after('arrival_prepared_at');
            $table->string('arrival_event_class')->nullable()->after('arrival_help_type');
            $table->string('arrival_encounter_type')->nullable()->after('arrival_event_class');
            $table->string('arrival_service_reason')->nullable()->after('arrival_encounter_type');
            $table->string('arrival_order_ref')->nullable()->after('arrival_service_reason');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn([
                'arrival_prepared_at',
                'arrival_help_type',
                'arrival_event_class',
                'arrival_encounter_type',
                'arrival_service_reason',
                'arrival_order_ref',
            ]);
        });
    }
};
