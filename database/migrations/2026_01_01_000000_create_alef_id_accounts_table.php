<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alef_id_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('issuer', 512);
            $table->string('subject', 255);
            $table->string('issuer_hash', 64);
            $table->string('subject_hash', 64);
            $table->timestamps();

            $table->unique(['issuer_hash', 'subject_hash'], 'alef_id_accounts_issuer_subject_unique');
            $table->unique(['user_id', 'issuer_hash'], 'alef_id_accounts_user_issuer_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alef_id_accounts');
    }
};
