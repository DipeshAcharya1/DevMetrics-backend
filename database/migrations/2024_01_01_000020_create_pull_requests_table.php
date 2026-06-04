<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Stores pull request data fetched from GitHub.
     */
    public function up(): void
    {
        Schema::create('pull_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('github_id')->unsigned();
            $table->integer('number');
            $table->string('title');
            $table->string('author');
            $table->string('state')->default('open'); // open | closed | merged
            $table->timestamp('github_created_at');
            $table->timestamp('merged_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->integer('additions')->default(0);
            $table->integer('deletions')->default(0);
            $table->integer('changed_files')->default(0);
            $table->timestamps();

            $table->unique(['repository_id', 'github_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pull_requests');
    }
};
