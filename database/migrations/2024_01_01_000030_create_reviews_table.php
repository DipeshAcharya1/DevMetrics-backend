<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Stores PR review data fetched from GitHub.
     */
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pull_request_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('github_id')->unsigned();
            $table->string('reviewer');
            $table->timestamp('submitted_at');
            $table->string('state'); // APPROVED | CHANGES_REQUESTED | COMMENTED | DISMISSED
            $table->timestamps();

            $table->unique(['pull_request_id', 'github_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
