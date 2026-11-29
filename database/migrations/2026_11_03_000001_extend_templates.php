<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Templates grow up (Einstellungen → Vorlagen):
 *
 * - `description` and `category` for the gallery;
 * - `folder` – where its notes go ("Journal/{{jahr}}"), or for a structure the
 *   name of the folder it creates; placeholders allowed;
 * - `structure` – the folders and notes of a whole folder tree, created together.
 *   Null for a template of one note;
 * - `package` and `package_key` – the package it came from, so reading a newer
 *   version of the package replaces instead of doubling;
 * - `draft_note_id` – the note in which its content is being edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table) {
            $table->text('description')->default('');
            $table->string('category', 60)->default('');
            $table->string('folder', 500)->default('');
            $table->json('structure')->nullable();
            $table->string('package', 120)->nullable();
            $table->string('package_key', 120)->nullable();
            $table->string('draft_note_id', 64)->nullable();
            $table->index(['package', 'package_key']);
        });
    }

    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table) {
            $table->dropIndex(['package', 'package_key']);
            $table->dropColumn(['description', 'category', 'folder', 'structure', 'package', 'package_key', 'draft_note_id']);
        });
    }
};
