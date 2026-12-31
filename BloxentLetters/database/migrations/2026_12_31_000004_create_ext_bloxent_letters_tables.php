<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_bloxent_letters', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('subject');
            $table->json('parts')->nullable();
            $table->string('trigger', 20)->nullable()->index();
            $table->unsignedInteger('hours')->default(24);
            $table->boolean('is_active')->default(false);
            $table->boolean('is_news')->default(true);
            $table->dateTime('since')->nullable();
            $table->string('to', 20)->default('readers');
            $table->string('who', 20)->default('all');
            $table->json('products')->nullable();
            $table->unsignedTinyInteger('percent')->nullable();
            $table->unsignedInteger('percent_days')->nullable();
            $table->string('state', 20)->default('draft')->index();
            $table->dateTime('send_at')->nullable();
            $table->unsignedInteger('presses')->default(0);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_letters_readers', function (Blueprint $table): void {
            $table->id();
            $table->string('mail')->unique();
            $table->string('token', 64)->unique();
            $table->dateTime('asked_at')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('left_at')->nullable();
            $table->timestamps();
        });
        Schema::create('ext_bloxent_letters_sent', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('letter_id')->constrained('ext_bloxent_letters')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('mail')->nullable()->index();
            $table->string('mark', 80);
            $table->string('about', 80)->nullable();
            $table->string('state', 10)->index();
            $table->string('error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['letter_id', 'mark']);
        });
    }

    public function down(): void
    {
        foreach (['ext_bloxent_letters_sent', 'ext_bloxent_letters_readers', 'ext_bloxent_letters'] as $one) {
            Schema::dropIfExists($one);
        }
    }
};
