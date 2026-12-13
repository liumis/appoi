<?php

use App\Support\FirstAdmin;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        FirstAdmin::createWhenNoUsers();
    }

    public function down(): void
    {
        //
    }
};
