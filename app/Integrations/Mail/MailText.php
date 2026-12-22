<?php

namespace App\Integrations\Mail;

/** Finds "Name: Nisha P" style details in an email, whether it is plain text or an HTML table. */
final class MailText
{
    /** @var list<string> */
    private readonly array $lines;

    /** @param  list<string>  $labels  every label the sender uses, so a label is never read as the value of the one before */
    public function __construct(string $text, string $html, private readonly array $labels)
    {
        $this->lines = [...self::split($text), ...self::split(self::plain($html))];
    }

    /** The whole email as text, for a person to read. */
    public static function readable(string $text, string $html): string
    {
        return implode("\n", self::split(trim($text) !== '' ? $text : self::plain($html)));
    }

    public function value(string ...$labels): ?string
    {
        $wanted = implode('|', array_map(fn (string $label) => preg_quote($label, '/'), $labels));

        foreach ($this->lines as $index => $line) {
            if (preg_match("/^(?:{$wanted})\\s*(?::|-|–)\\s*(\\S.*)$/iu", $line, $parts) === 1) {
                return trim($parts[1]);
            }

            if (preg_match("/^(?:{$wanted})\\s*[:–-]?$/iu", $line) === 1) {
                $next = $this->lines[$index + 1] ?? '';

                // Some tables put the colon in a cell of its own.
                if ($next === ':') {
                    $next = $this->lines[$index + 2] ?? '';
                }

                if ($next !== '' && ! $this->isLabel($next)) {
                    return ltrim($next, ': ');
                }
            }
        }

        return null;
    }

    private function isLabel(string $line): bool
    {
        return preg_match('/^(?:'.implode('|', array_map(fn (string $label) => preg_quote($label, '/'), $this->labels)).')\s*(?:[:–-].*)?$/iu', $line) === 1;
    }

    private static function plain(string $html): string
    {
        $html = (string) preg_replace('#<(style|script|head)\b.*?</\1>#is', ' ', $html);
        $html = (string) preg_replace('/\s+/u', ' ', $html);
        $html = (string) preg_replace('#<br\s*/?>|</(?:p|div|td|th|tr|li|h[1-6]|table)>#i', "\n", $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        $lines = array_map(fn (string $line) => trim((string) preg_replace('/[\s\x{00A0}*]+/u', ' ', $line)), preg_split('/\R/u', $text) ?: []);

        return array_values(array_filter($lines, fn (string $line) => $line !== ''));
    }
}
