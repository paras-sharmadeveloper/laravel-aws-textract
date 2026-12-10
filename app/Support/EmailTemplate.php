<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Every email's subject and text lives in resources/views/emails/, one Blade file per email:
 *   emails/admin/     to the DPS team
 *   emails/affiliate/ to affiliates
 *   emails/merchant/  to merchants (business owners)
 *   emails/layout/    the shared design every email is sent in
 *
 * A template starts with "Subject: …", then a blank line, then the text. A blank line starts a
 * new paragraph. Write values with {{ }} as usual; the text is sent as plain text in the layout.
 */
class EmailTemplate
{
    /** @return array{0: string, 1: string} [subject, body] */
    public static function render(string $name, array $data = []): array
    {
        $text = html_entity_decode(view("emails.{$name}", $data)->render(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\r\n", "\n", $text);

        if (!preg_match('/^\s*Subject:[ \t]*(.+?)[ \t]*\n(.*)$/s', $text, $m)) {
            throw new \InvalidArgumentException("Email template emails.{$name} must start with \"Subject: …\".");
        }

        // Paragraphs are separated by one blank line; trailing spaces and extra blank lines go
        $lines = array_map('rtrim', explode("\n", trim($m[2])));
        $body = preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines));

        return [Str::squish($m[1]), $body];
    }
}
