<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fast_books', function (Blueprint $table): void {
            $table->string('owner', 64)->primary();
            $table->json('book');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fast_books');
    }
};
