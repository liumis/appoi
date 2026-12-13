<?php

namespace App\Services\Espbi;

class CompositionPreview
{
    /**
     * @var array<string, string>
     */
    private const OBSERVATIONS = [
        '75322-8' => 'Nusiskundimai',
        '11348-0' => 'Anamnezė',
        '8716-3' => 'Būklės įvertinimas',
        '56447-6' => 'Tyrimų ir konsultacijų planas',
        '30954-2' => 'Atliktų tyrimų aprašymas',
        '62387-6' => 'Taikytas gydymas',
        '39223-3' => 'Rekomendacijos',
        '48767-8' => 'Pastabos',
    ];

    public static function diagnosisCode(string $xml): string
    {
        if (preg_match('#TLK-10-AM"\s*/>\s*<code value="([^"]+)"#s', $xml, $match) !== 1) {
            return '';
        }

        return self::decode($match[1]);
    }

    public static function text(string $xml, string $document): string
    {
        $lines = match ($document) {
            'e025' => self::observations($xml),
            'diagnosis' => self::diagnosis($xml),
            'referral' => self::referral($xml),
            'prescription' => self::prescription($xml),
            default => [],
        };

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private static function observations(string $xml): array
    {
        $lines = [];

        foreach (self::blocks($xml, 'Observation') as $block) {
            $code = self::attribute($block, 'code');
            $value = self::attribute($block, 'valueString');
            $label = self::OBSERVATIONS[$code] ?? null;

            if ($label !== null && $value !== '') {
                $lines[] = $label.': '.$value;
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function diagnosis(string $xml): array
    {
        $lines = [];

        foreach (self::blocks($xml, 'Condition') as $block) {
            $code = '';
            $title = '';

            if (preg_match('#TLK-10-AM"/>\s*<code value="([^"]+)"/>\s*<display value="([^"]*)"#s', $block, $match) === 1) {
                $code = self::decode($match[1]);
                $title = self::decode($match[2]);
            }

            if ($code !== '') {
                $lines[] = 'TLK-10-AM: '.trim($code.' '.$title);
            }

            $type = self::extensionDisplay($block, 'diagnosisType');
            $status = self::extensionDisplay($block, 'clinicalStatus');
            $notes = self::attribute($block, 'notes');
            $circumstances = self::extensionValue($block, 'decisionCircumstances');

            if ($type !== '') {
                $lines[] = 'Tipas: '.$type;
            }

            if ($status !== '') {
                $lines[] = 'Būsena: '.$status;
            }

            if ($notes !== '') {
                $lines[] = 'Detalus aprašymas: '.$notes;
            }

            if ($circumstances !== '') {
                $lines[] = 'Sprendimo aplinkybės: '.$circumstances;
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function referral(string $xml): array
    {
        $lines = [];
        $target = self::extensionDisplay($xml, 'targetQualification');
        $note = self::attribute($xml, 'clinicalNotes');

        if ($target !== '') {
            $lines[] = 'Siuntimas: '.$target;
        }

        if ($note !== '') {
            $lines[] = 'Aprašymas: '.$note;
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function prescription(string $xml): array
    {
        $lines = [];
        $name = self::extensionValue($xml, 'otherName');
        $dosage = '';

        if (preg_match('#<additionalInstructions>\s*<text value="([^"]*)"#', $xml, $match) === 1) {
            $dosage = self::decode($match[1]);
        }

        $code = '';

        if (preg_match('#TLK-10-AM"/><code value="([^"]+)"#', $xml, $match) === 1) {
            $code = self::decode($match[1]);
        }

        if ($name !== '') {
            $lines[] = 'Pavadinimas: '.$name;
        }

        if ($dosage !== '') {
            $lines[] = 'Vartojimas: '.$dosage;
        }

        if ($code !== '') {
            $lines[] = 'TLK-10-AM: '.$code;
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function blocks(string $xml, string $tag): array
    {
        if (preg_match_all('#<'.$tag.'\b[^>]*>(.*?)</'.$tag.'>#s', $xml, $matches) !== false) {
            return $matches[1];
        }

        return [];
    }

    private static function attribute(string $xml, string $name): string
    {
        if (preg_match('#<'.$name.' value="([^"]*)"#', $xml, $match) !== 1) {
            return '';
        }

        return self::decode($match[1]);
    }

    private static function extensionDisplay(string $xml, string $extension): string
    {
        if (preg_match('~<extension url="[^"]*#'.preg_quote($extension, '~').'".*?<display value="([^"]*)"~s', $xml, $match) !== 1) {
            return '';
        }

        return self::decode($match[1]);
    }

    private static function extensionValue(string $xml, string $extension): string
    {
        if (preg_match('~<extension url="[^"]*#'.preg_quote($extension, '~').'".*?<valueString value="([^"]*)"~s', $xml, $match) !== 1) {
            return '';
        }

        return self::decode($match[1]);
    }

    private static function decode(string $value): string
    {
        return trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
