<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The chapters of the help page, in reading order. The value is the anchor
 * in the address (`/hilfe#schreiben`) and the name of the chapter's view
 * (resources/views/livewire/help/{value}.blade.php).
 */
enum HelpChapter: string
{
    case Overview = 'ueberblick';
    case FirstSteps = 'erste-schritte';
    case Writing = 'schreiben';
    case Organizing = 'ordnen';
    case Finding = 'finden';
    case Selection = 'mehrere';
    case Pdfs = 'pdfs';
    case Assistant = 'assistent';
    case Teamwork = 'zusammenarbeit';
    case Offline = 'offline';
    case History = 'versionen';
    case Export = 'export';
    case Settings = 'einstellungen';
    case Phone = 'handy';
    case Shortcuts = 'tastenkuerzel';
    case Questions = 'fragen';

    /** Heading in the table of contents and above the chapter (UI text). */
    public function title(): string
    {
        return match ($this) {
            self::Overview => __('Überblick'),
            self::FirstSteps => __('Erste Schritte'),
            self::Writing => __('Notizen schreiben'),
            self::Organizing => __('Ordner, Labels und Anheften'),
            self::Finding => __('Suchen und Finden'),
            self::Selection => __('Mehrere Notizen auf einmal'),
            self::Pdfs => 'PDFs',
            self::Assistant => __('Der AI-Assistant'),
            self::Teamwork => __('Gemeinsam arbeiten'),
            self::Offline => __('Offline arbeiten'),
            self::History => __('Versionen und Papierkorb'),
            self::Export => __('Export, Drucken und Sicherungen'),
            self::Settings => __('Einstellungen'),
            self::Phone => __('Am Handy und Tablet'),
            self::Shortcuts => __('Tastenkürzel'),
            self::Questions => __('Häufige Fragen'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Overview => 'notes',
            self::FirstSteps => 'person',
            self::Writing => 'pen',
            self::Organizing => 'folder',
            self::Finding => 'search',
            self::Selection => 'select',
            self::Pdfs => 'pdf',
            self::Assistant => 'sparkles',
            self::Teamwork => 'people',
            self::Offline => 'offline',
            self::History => 'clock',
            self::Export => 'download',
            self::Settings => 'gear',
            self::Phone => 'device',
            self::Shortcuts => 'text',
            self::Questions => 'info',
        };
    }
}
