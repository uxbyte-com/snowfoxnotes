<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who reads the scanned pages of a PDF. Text a PDF already carries needs none of
 * this: the browser takes it out with pdf.js, whatever is chosen here.
 */
enum OcrMode: string
{
    case Off = 'off';

    /** Tesseract in the browser of whoever has the app open – nothing leaves the instance. */
    case Browser = 'browser';

    /** Mistral OCR, with a key of the instance's own. */
    case Mistral = 'mistral';

    public function label(): string
    {
        return match ($this) {
            self::Off => __('Aus'),
            self::Browser => __('Im Browser'),
            self::Mistral => 'Mistral',
        };
    }
}
