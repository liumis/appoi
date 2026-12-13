<?php

use App\Services\Sms\SmsText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('body');
            $table->boolean('is_reminder')->default(false);
            $table->timestamps();
        });

        Schema::create('sms_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('device_id');
            $table->unsignedTinyInteger('sim')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sms_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone');
            $table->text('body');
            $table->string('device')->nullable();
            $table->string('gateway_id')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index('gateway_id');
        });

        Schema::table('visit_types', function (Blueprint $table) {
            $table->boolean('sms_enabled')->default(true)->after('default_time');
            $table->foreignId('sms_device_id')->nullable()->after('sms_enabled')->constrained()->nullOnDelete();
        });

        DB::table('sms_templates')->insert([
            'name' => 'Priminimas',
            'body' => SmsText::DEFAULT,
            'is_reminder' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('visit_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sms_device_id');
            $table->dropColumn('sms_enabled');
        });

        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('sms_devices');
        Schema::dropIfExists('sms_templates');
    }
};
