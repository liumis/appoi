<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_descriptions', function (Blueprint $table) {
            $table->text('complaint')->nullable();
            $table->text('anamnesis')->nullable();
            $table->text('objective')->nullable();
            $table->text('plan')->nullable();
            $table->text('tests')->nullable();
            $table->text('treatment')->nullable();
            $table->text('recommendations')->nullable();
            $table->text('remarks')->nullable();
        });

        foreach (DB::table('visit_descriptions')->select('id', 'description')->get() as $row) {
            DB::table('visit_descriptions')->where('id', $row->id)->update([
                'treatment' => $row->description,
            ]);
        }

        Schema::table('visit_descriptions', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }

    public function down(): void
    {
        Schema::table('visit_descriptions', function (Blueprint $table) {
            $table->text('description')->nullable();
        });

        foreach (DB::table('visit_descriptions')->select('id', 'treatment')->get() as $row) {
            DB::table('visit_descriptions')->where('id', $row->id)->update([
                'description' => $row->treatment,
            ]);
        }

        Schema::table('visit_descriptions', function (Blueprint $table) {
            $table->dropColumn([
                'complaint',
                'anamnesis',
                'objective',
                'plan',
                'tests',
                'treatment',
                'recommendations',
                'remarks',
            ]);
        });
    }
};
