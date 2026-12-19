<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class Translator
{
    /** DeepL target languages by dashboard locale. */
    public const TARGETS = [
        'da' => 'DA', 'de' => 'DE', 'en' => 'EN-US', 'es' => 'ES', 'fr' => 'FR', 'it' => 'IT',
        'pl' => 'PL', 'pt' => 'PT-BR', 'vi' => 'VI', 'tr' => 'TR', 'ru' => 'RU', 'uk' => 'UK',
        'hi' => 'HI', 'th' => 'TH', 'zh' => 'ZH-HANS', 'zh_TW' => 'ZH-HANT', 'ja' => 'JA', 'ko' => 'KO',
    ];

    public function enabled(): bool
    {
        return (string) config('shiori.deepl_key') !== '';
    }

    /**
     * Translates the text into the language of a dashboard locale with DeepL.
     * Returns null if there is nothing to translate: no API key, the text is already in that language,
     * DeepL doesn't offer the language or the request failed. The message is then sent as it is.
     */
    public function translate(string $text, string $locale): ?string
    {
        $target = self::TARGETS[$locale] ?? null;
        if (! $this->enabled() || $target === null || trim($text) === '') {
            return null;
        }

        try {
            $result = Http::timeout(10)
                ->withHeaders(['Authorization' => 'DeepL-Auth-Key '.config('shiori.deepl_key')])
                ->post($this->endpoint(), ['text' => [$text], 'target_lang' => $target, 'preserve_formatting' => true])
                ->throw()
                ->json('translations.0');
        } catch (Throwable) {
            return null;
        }

        if (! is_array($result)) {
            return null;
        }
        // DeepL reports the source only by base language, e.g. ZH for both Chinese variants.
        $source = strtoupper((string) ($result['detected_source_language'] ?? ''));
        if ($source === strtok($target, '-')) {
            return null;
        }
        $translation = trim((string) ($result['text'] ?? ''));

        return $translation === '' || $translation === trim($text) ? null : $translation;
    }

    /** Free API keys end in :fx and only work on the free endpoint. */
    private function endpoint(): string
    {
        $free = str_ends_with((string) config('shiori.deepl_key'), ':fx');

        return ($free ? 'https://api-free.deepl.com' : 'https://api.deepl.com').'/v2/translate';
    }
}
