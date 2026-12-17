<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_groups', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->unique();
            $table->string('name', 80);
            $table->string('description')->nullable();
            $table->text('rules');
            $table->text('disclaimer')->nullable();
            $table->boolean('announcement_only')->default(false);
            $table->timestamps();
        });

        Schema::create('chat_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // active, requested (demande), invited (invitation), banned (exclu)
            $table->string('status', 15)->default('active');
            $table->boolean('is_moderator')->default(false);
            $table->boolean('is_muted')->default(false);
            $table->unsignedSmallInteger('warnings')->default(0);
            $table->dateTime('suspended_until')->nullable();
            $table->dateTime('rules_accepted_at')->nullable();
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->timestamps();
            $table->unique(['chat_group_id', 'user_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('client_id', 64)->nullable();
            $table->string('type', 10)->default('text');
            $table->text('body')->nullable();
            $table->string('file')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('reply_to_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->json('mentions')->nullable();
            $table->dateTime('pinned_at')->nullable();
            $table->dateTime('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['chat_group_id', 'id']);
            $table->index(['chat_group_id', 'updated_at']);
            $table->unique(['user_id', 'client_id']);
        });

        Schema::create('message_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason');
            $table->string('status', 15)->default('open');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['message_id', 'user_id']);
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
        });

        Schema::create('push_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token')->unique();
            $table->string('platform', 10)->nullable();
            $table->timestamps();
        });

        $common = "1. Restez respectueux et bienveillant.\n2. Pas de politique, d'insulte ni de rumeur.\n3. Pas de publicité sans l'accord d'un modérateur.\n4. Ce qui est partagé ici reste ici.";
        $now = now();
        DB::table('chat_groups')->insert([
            ['type' => 'members', 'name' => 'Membres', 'description' => 'Échanges, entraide, sujets de prière', 'rules' => $common, 'disclaimer' => null, 'created_at' => $now, 'updated_at' => $now],
            ['type' => 'leaders', 'name' => 'Leaders', 'description' => 'Coordination et organisation des activités', 'rules' => $common, 'disclaimer' => null, 'created_at' => $now, 'updated_at' => $now],
            ['type' => 'finance', 'name' => 'Liberté financière', 'description' => 'Gestion financière, épargne, entrepreneuriat',
                'rules' => $common."\n5. Il est interdit de demander de l'argent sans autorisation.\n6. Il est interdit de promouvoir un investissement, un prêt ou un système de parrainage.",
                'disclaimer' => "Les échanges de ce groupe ont un but pédagogique. Ils ne constituent pas un conseil financier professionnel. N'envoyez jamais d'argent à la suite d'un message reçu ici.", 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        foreach (['push_tokens', 'app_notifications', 'message_reports', 'messages', 'chat_memberships', 'chat_groups'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
