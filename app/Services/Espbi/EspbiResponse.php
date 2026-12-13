<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Vienos ESPBI užklausos rezultatas.
 * Kūnas paliekamas kvietėjui, bet pagalbiniai metodai iš jo ištraukia tik identifikatorius ir klaidos tekstą.
 */
class EspbiResponse
{
    public function __construct(
        public readonly int $code,
        public readonly string $headers,
        public readonly string $body,
        public readonly string $error = '',
    ) {
    }

    public function successful(int ...$codes): bool
    {
        $accepted = $codes === [] ? [200] : $codes;

        return in_array($this->code, $accepted, true);
    }

    /**
     * Sukurtos resurso nuoroda, pavyzdžiui Composition/123/_history/456.
     */
    public function created(string $type): string
    {
        $text = $this->headers . "\n" . $this->body;
        if (preg_match('~' . $type . '/(\d+)/_history/(\d+)~', $text, $match)) {
            return $type . '/' . $match[1] . '/_history/' . $match[2];
        }
        if (preg_match('~' . $type . '/(\d+)~', $text, $match)) {
            return $type . '/' . $match[1];
        }

        return '';
    }

    public function compositionId(): string
    {
        if (preg_match('#Composition/(\d+)#', $this->created('Composition'), $match)) {
            return $match[1];
        }

        return '';
    }

    /**
     * Trumpas klaidos tekstas iš OperationOutcome. Jei serveris jo negrąžino, grąžinamas bendras sakinys.
     */
    public function issues(): string
    {
        preg_match_all('/(?:display|details) value="([^"]+)"/', $this->body, $match);
        $lines = [];
        foreach ($match[1] as $value) {
            $text = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($text !== '' && !in_array($text, $lines, true)) {
                $lines[] = $text;
            }
        }
        $text = implode(' ', array_slice($lines, 0, 4));

        return $text !== '' ? $text : 'Serveris negrąžino paaiškinimo';
    }

    public function failureText(): string
    {
        return trim('HTTP ' . $this->code . ' ' . $this->issues() . ' ' . $this->error);
    }
}
