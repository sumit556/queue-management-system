<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('customer_name', 100);
            $table->enum('status', ['waiting', 'serving', 'completed', 'skipped'])
                ->default('waiting');
            $table->timestamps();
            $table->index(['status', 'id']);

        });
         DB::statement(
            "CREATE UNIQUE INDEX tickets_one_serving ON tickets (status) WHERE status = 'serving'"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
