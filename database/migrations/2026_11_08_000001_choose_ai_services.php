<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The AI-Assistant no longer talks to DeepSeek: an admin chooses OpenAI,
 * Mistral or an own server. The DeepSeek key goes, and with it a DeepSeek
 * model – the assistant stays off until a service is chosen. Dictation ran
 * on OpenAI before, so an instance with an OpenAI key keeps it running.
 */
return new class extends Migration
{
    public function up(): void
    {
        $settings = DB::table('app_settings');
        (clone $settings)->where('key', 'secret_deepseek')->delete();
        (clone $settings)->where('key', 'ai_model')->where('value', 'like', 'deepseek%')->delete();

        $hasOpenai = (clone $settings)->where('key', 'secret_openai')->whereNotNull('value')->where('value', '!=', '')->exists();
        $chosen = (clone $settings)->where('key', 'ai_transcribe_provider')->exists();
        if ($hasOpenai && ! $chosen) {
            (clone $settings)->insert(['key' => 'ai_transcribe_provider', 'value' => 'openai']);
            // The model it used so far – OpenAI has no default built in any more.
            if (! (clone $settings)->where('key', 'ai_transcribe_model')->exists()) {
                (clone $settings)->insert(['key' => 'ai_transcribe_model', 'value' => 'whisper-1']);
            }
        }
    }

    public function down(): void
    {
        //
    }
};
