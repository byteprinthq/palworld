<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('palworld_jobs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('kind', 16);
            $table->string('status', 12)->index();
            $table->string('step', 12);
            $table->string('note', 32)->nullable();
            $table->unsignedInteger('tick')->default(0);
            $table->longText('data');
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
        });
        Schema::create('palworld_plans', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->unsignedInteger('user_id')->nullable();
            $table->boolean('watched')->default(true)->index();
            $table->text('restart')->nullable();
            $table->text('memory')->nullable();
            $table->unsignedBigInteger('next_at')->nullable();
            $table->string('note', 32)->nullable();
            $table->mediumText('samples')->nullable();
            $table->timestamps();
        });
        Schema::create('palworld_people', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('server_id');
            $table->string('account', 90);
            $table->string('name', 100);
            $table->unsignedInteger('level')->nullable();
            $table->unsignedInteger('minutes')->default(0);
            $table->unsignedBigInteger('first_at');
            $table->unsignedBigInteger('last_at');
            $table->unique(['server_id', 'account']);
        });
    }

    public function down(): void
    {
        foreach (['palworld_people', 'palworld_plans', 'palworld_jobs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
