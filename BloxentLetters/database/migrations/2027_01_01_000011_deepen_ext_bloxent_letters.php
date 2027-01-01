<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_bloxent_letters_designs', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 191)->unique();
            $table->string('tongue', 10)->default('en');
            $table->json('made');
            $table->json('old');
            $table->string('written', 64);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_letters_ways', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->text('goes_to');
            $table->string('name', 80)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'kind']);
        });
        Schema::create('ext_bloxent_letters_texts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('about', 191)->nullable();
            $table->string('state', 10)->default('waiting');
            $table->string('error')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        foreach (['texts', 'ways', 'designs'] as $one) {
            Schema::dropIfExists("ext_bloxent_letters_$one");
        }
    }
};
