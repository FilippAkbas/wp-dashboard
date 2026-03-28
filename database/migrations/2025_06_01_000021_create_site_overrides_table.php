<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('child_domain')->index();
            $table->string('option_name');
            $table->longText('option_value')->nullable();
            $table->timestamps();

            $table->unique(['child_domain', 'option_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_overrides');
    }
};
