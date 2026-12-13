<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * FHIR XML pagalbininkai. Jie neišsiunčia užklausų.
 */
class EspbiXml
{
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public static function clip(string $value, int $limit = 400): string
    {
        $value = trim($value);

        return mb_strlen($value) > $limit ? mb_substr($value, 0, $limit) : $value;
    }

    /**
     * @return list<string>
     */
    public static function resourceIds(string $xml, string $type): array
    {
        preg_match_all('#<id>[^<]*' . preg_quote($type, '#') . '/(\d+)#', $xml, $match);
        if ($match[1] !== []) {
            return array_values(array_unique($match[1]));
        }
        preg_match_all('#(?<![A-Za-z])' . preg_quote($type, '#') . '/(\d+)/_history/#', $xml, $match);

        return array_values(array_unique($match[1]));
    }

    public static function versioned(EspbiResponse $response, string $type, string $id): string
    {
        $text = $response->headers . "\n" . $response->body;
        if (preg_match('~' . preg_quote($type . '/' . $id, '~') . '/_history/(\d+)~', $text, $match)) {
            return $type . '/' . $id . '/_history/' . $match[1];
        }

        return $type . '/' . $id;
    }

    public static function personName(string $xml): string
    {
        preg_match('/<given value="([^"]*)"/', $xml, $given);
        preg_match('/<family value="([^"]*)"/', $xml, $family);

        return trim(html_entity_decode(($given[1] ?? '') . ' ' . ($family[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function birthDate(string $xml): string
    {
        if (preg_match('/<birthDate value="(\d{4}-\d{2}-\d{2})/', $xml, $match)) {
            return $match[1];
        }

        return '';
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function qualification(string $xml): array
    {
        if (preg_match('#QualificationCode"/>\s*<code value="([^"]+)"/>\s*<display value="([^"]*)"#s', $xml, $match)) {
            return [$match[1], html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')];
        }

        return ['', ''];
    }

    public static function observation(string $cid, string $code, string $text, string $patient): string
    {
        $value = $text === '' ? '' : '<valueString value="' . self::escape($text) . '"/>';

        return <<<XML
    <entry><id>{$cid}</id><content type="text/xml">
        <Observation xmlns="http://hl7.org/fhir">
            <name><coding><system value="http://loinc.org"/><code value="{$code}"/></coding></name>
            {$value}
            <status value="final"/>
            <reliability value="ok"/>
            <subject><reference value="{$patient}"/></subject>
        </Observation>
    </content></entry>
XML;
    }
}
