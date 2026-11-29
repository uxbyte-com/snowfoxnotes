<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Every key in `app_settings`. Values are stored as strings; the typed
 * accessors live in App\Settings\InstanceSettings.
 */
enum SettingKey: string
{
    case InviteCode = 'invite_code';
    case InviteRole = 'invite_role';
    case TrashDays = 'trash_days';

    /** Who answers in the AI-Assistant and who takes dictation (App\Enums\AiProvider); absent means off. */
    case AiChatProvider = 'ai_chat_provider';
    case AiTranscribeProvider = 'ai_transcribe_provider';

    /** The model ids sent to those services; absent means the service's default. */
    case AiModel = 'ai_model';
    case TranscribeModel = 'ai_transcribe_model';

    /** The address of an own server with the OpenAI interface, such as http://localhost:11434/v1. */
    case AiLocalUrl = 'ai_local_url';

    /** Unix timestamp until which OCR rests after a provider-side failure. */
    case OcrPausedUntil = 'pdf_text_pause';
    case OcrPauseReason = 'pdf_text_pause_reason';

    /** Who reads scanned pages (App\Enums\OcrMode). */
    case OcrMode = 'ocr_mode';

    /** '1' when PDFs of restricted folders may go to Mistral too. */
    case OcrPrivate = 'ocr_private';

    /** '1' when AI apps may connect via MCP (App\Http\Controllers\McpController). */
    case McpEnabled = 'mcp_enabled';

    /** Unix timestamp of the last trash purge. */
    case PurgedAt = 'purged_at';

    /** Encrypted API keys, one per provider. */
    case SecretOpenai = 'secret_openai';
    case SecretMistral = 'secret_mistral';
    case SecretLocal = 'secret_local';

    /** Sending mail over SMTP (App\Services\Mail\InstanceMailer); the password is stored encrypted. */
    case MailHost = 'mail_host';
    case MailPort = 'mail_port';
    case MailSecurity = 'mail_security';
    case MailUsername = 'mail_username';
    case MailPassword = 'mail_password';
    case MailFromAddress = 'mail_from_address';
    case MailFromName = 'mail_from_name';

    /** How the instance presents itself (App\Settings\Branding) – unset: Snowfox Notes. */
    case BrandName = 'brand_name';
    case BrandAccent = 'brand_accent';
    case BrandLogo = 'brand_logo';
    case BrandWelcome = 'brand_welcome';
    case BrandImprintUrl = 'brand_imprint_url';
    case BrandPrivacyUrl = 'brand_privacy_url';
    case BrandCss = 'brand_css';

    /** The language of the instance (App\Enums\Language) – for the sign-in page and accounts that chose none. */
    case Language = 'language';

    /** Looking for new versions (App\Services\Update\UpdateCheck): '0' when an admin switched it off, the time of the last look, what it found (JSON). */
    case UpdateCheck = 'update_check';
    case UpdateCheckedAt = 'update_checked_at';
    case UpdateLatest = 'update_latest';

    /** The last backup of the whole instance – Unix time and who took it (App\Http\Controllers\BackupController). */
    case FullBackupAt = 'full_backup_at';
    case FullBackupBy = 'full_backup_by';

    /**
     * The automatic backup (App\Services\Backup\AutoBackup): how often, how many to keep, when the last
     * one was done and what went wrong last – and where a copy goes (WebDAV, the password encrypted).
     */
    case AutoBackupEvery = 'auto_backup_every';
    case AutoBackupKeep = 'auto_backup_keep';
    case AutoBackupDoneAt = 'auto_backup_done_at';
    case AutoBackupProblem = 'auto_backup_problem';
    case OffsiteUrl = 'offsite_url';
    case OffsiteUser = 'offsite_user';
    case OffsitePassword = 'offsite_password';
    case OffsiteDoneAt = 'offsite_done_at';
    case OffsiteProblem = 'offsite_problem';

    /** The instance's own key pair for push messages (App\Services\Push\Vapid) – made on first use, the private half encrypted. */
    case VapidPublic = 'vapid_public';
    case VapidPrivate = 'vapid_private';

    /** The secret address a cron service calls, and when it last did (App\Http\Controllers\TickController). */
    case TickToken = 'tick_token';
    case TickAt = 'tick_at';
}
