<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The client room, rebuilt. Added, nothing dropped:
 * - the materials and codes used in a project (its paint, wood, sockets…);
 * - people let into a room besides its client, each with a link, a PIN and
 *   the sections they may see: a site supervisor posts the progress updates;
 * - who posted an update or wrote a comment, and whether an update still
 *   waits for the studio's OK;
 * - a drawing sent again after it was sent back (replaces_id);
 * - the sections the studio keeps out of a room.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);                 // ProjectMaterial::CATEGORIES
            $table->string('name', 160);
            $table->string('brand', 120)->nullable();
            $table->string('code', 80)->nullable();         // the colour code, the reference to order it by
            $table->string('color', 9)->nullable();         // #hex, for a paint without a photo
            $table->json('places')->nullable();             // the rooms it is in; none: everywhere
            $table->text('details')->nullable();
            $table->string('supplier', 160)->nullable();
            $table->string('supplier_phone', 40)->nullable();
            $table->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $table->string('image_path')->nullable();       // both on the private disk
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->date('warranty_until')->nullable();
            $table->foreignId('room_choice_option_id')->nullable()->constrained()->nullOnDelete();   // brought in from the client's pick
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('room_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_room_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('role', 20)->default('supervisor');   // RoomMember::ROLES
            $table->string('phone', 40)->nullable();
            $table->string('token', 40)->unique();
            $table->text('pin');                            // encrypted, as the room's own
            $table->string('lang', 2)->default('ku');
            $table->json('sees')->nullable();               // the sections they may open
            $table->boolean('can_post')->default(true);     // progress updates with photos
            $table->boolean('needs_ok')->default(false);    // their updates wait for the studio
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::table('client_rooms', function (Blueprint $table) {
            $table->json('hidden_sections')->nullable();
        });

        Schema::table('project_updates', function (Blueprint $table) {
            $table->foreignId('room_member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name', 120)->nullable();   // kept when the person is removed
            $table->boolean('is_waiting')->default(false);
            $table->timestamp('seen_at')->nullable();         // the studio has seen a member's update
        });

        Schema::table('room_comments', function (Blueprint $table) {
            $table->foreignId('room_member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name', 120)->nullable();
        });

        Schema::table('room_drawings', function (Blueprint $table) {
            $table->foreignId('replaces_id')->nullable()->constrained('room_drawings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('room_drawings', fn (Blueprint $table) => $table->dropConstrainedForeignId('replaces_id'));
        Schema::table('room_comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_member_id');
            $table->dropColumn('author_name');
        });
        Schema::table('project_updates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_member_id');
            $table->dropColumn(['author_name', 'is_waiting', 'seen_at']);
        });
        Schema::table('client_rooms', fn (Blueprint $table) => $table->dropColumn('hidden_sections'));
        Schema::dropIfExists('room_members');
        Schema::dropIfExists('project_materials');
    }
};
