<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['author_id']);
            $table->dropForeign(['cabinet_id']);
            $table->dropForeign(['doctor_id']);

            $table->unsignedBigInteger('author_id')->nullable()->change();
            $table->unsignedBigInteger('cabinet_id')->nullable()->change();
            $table->unsignedBigInteger('doctor_id')->nullable()->change();

            $table->foreign('author_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('cabinet_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('doctor_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('notes', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('work_schedules', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_schedules', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users');
        });

        Schema::table('notes', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users');
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['author_id']);
            $table->dropForeign(['cabinet_id']);
            $table->dropForeign(['doctor_id']);

            $table->unsignedBigInteger('author_id')->nullable(false)->change();
            $table->unsignedBigInteger('cabinet_id')->nullable(false)->change();
            $table->unsignedBigInteger('doctor_id')->nullable(false)->change();

            $table->foreign('author_id')->references('id')->on('users');
            $table->foreign('cabinet_id')->references('id')->on('users');
            $table->foreign('doctor_id')->references('id')->on('users');
        });
    }
};
