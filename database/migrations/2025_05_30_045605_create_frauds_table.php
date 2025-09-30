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
        Schema::create('frauds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            // $table->string('analysis_id');
            $table->string('original_file')->nullable();
            $table->string('file_url')->nullable();
            $table->string('url')->nullable();
            $table->enum('type',['file','url']);
            $table->date('uploaded_at')->nullable();
            $table->string('risk_score')->nullable();
            $table->enum('status', ['pending', 'fraud', 'safe'])->default('pending');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('frauds');
    }
};
