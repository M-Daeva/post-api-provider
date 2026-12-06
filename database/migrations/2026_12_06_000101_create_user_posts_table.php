<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seed_id')->nullable()->index();
            $table->string('title');
            $table->text('body')->nullable();
            $table->json('tags')->nullable();
            $table->json('reactions')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('post_user_id')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'seed_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_posts');
    }
};
