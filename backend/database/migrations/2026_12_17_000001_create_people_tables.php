<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('phone', 20)->nullable()->unique();
            $table->dateTime('phone_verified_at')->nullable();
            $table->string('role', 20)->default('member');
            // pending = « invité » : accès limité jusqu'à la validation
            $table->string('status', 20)->default('pending')->index();
            $table->dateTime('consent_at')->nullable();
            $table->dateTime('deletion_requested_at')->nullable();
            $table->json('notification_prefs')->nullable();
            $table->dateTime('last_login_at')->nullable();
        });

        Schema::create('access_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('device')->nullable();
            $table->string('ip', 45)->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at');
            $table->timestamps();
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('destination')->index();
            $table->string('code'); // haché
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at');
            $table->timestamps();
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('last_name', 80);
            $table->string('first_names', 120);
            $table->string('photo')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->string('profession', 120)->nullable();
            $table->string('bio', 300)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->date('joined_at')->nullable();
            $table->date('baptized_at')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->json('hidden_fields')->nullable();
            $table->boolean('birthday_message')->default(true);
            $table->timestamps();
            $table->index(['last_name', 'first_names']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description')->nullable();
            $table->foreignId('leader_id')->nullable()->constrained('members')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('department_member', function (Blueprint $table) {
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->primary(['department_id', 'member_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('action', 60);
            $table->string('subject')->nullable();
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->dateTime('created_at')->index();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['settings', 'audit_logs', 'department_member', 'departments', 'members', 'otp_codes', 'access_tokens'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropIndex(['status']);
            $table->dropColumn(['phone', 'phone_verified_at', 'role', 'status', 'consent_at', 'deletion_requested_at', 'notification_prefs', 'last_login_at']);
        });
    }
};
