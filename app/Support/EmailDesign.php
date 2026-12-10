<?php

namespace App\Support;

/**
 * Turns an email's plain text into the client's email design (resources/views/emails/layout).
 * The same simple marks work in the template files and in the texts edited under
 * Integrations → Email:
 *
 *   Eyebrow: AFFILIATE PORTAL        gold label in the dark header, under the logo
 *   Preview: Choose your password…   the inbox preview line (not shown in the email)
 *   # Welcome aboard, *Jane.*        the big heading; *…* is the gold italic part
 *   [Choose your password](https://…)   alone on a line: the dark button
 *   View submission and files: https://…  alone on a line: a button too
 *   YOUR SIGN-IN                     a paragraph whose first line is in CAPITALS is a box;
 *   Email: jane@example.com          "Label: value" lines in it become rows,
 *   1. **Set your password.** …      "1. …" lines become numbered steps
 *   !YOUR SIGN-IN                    "!" before the box title: the dark box
 *   > Can't see the button? …        a small grey note
 *   **bold**, [label](https://…) and bare links work inside any paragraph.
 *
 * A blank line starts a new paragraph or block.
 */
class EmailDesign
{
    /** @return array{eyebrow: ?string, preview: ?string, headline: ?string, blocks: array} */
    public static function parse(string $text): array
    {
        $design = ['eyebrow' => null, 'preview' => null, 'headline' => null, 'blocks' => []];
        $chunks = preg_split("/\n\s*\n/", trim(str_replace("\r\n", "\n", $text)));

        foreach ($chunks as $chunk) {
            $lines = array_values(array_filter(array_map('rtrim', explode("\n", $chunk)), fn($l) => trim($l) !== ''));

            // Header lines may share a paragraph with each other
            while ($lines && preg_match('/^(Eyebrow|Preview):\s*(.*)$/i', trim($lines[0]), $m)) {
                $design[strtolower($m[1]) === 'eyebrow' ? 'eyebrow' : 'preview'] = trim($m[2]);
                array_shift($lines);
            }
            if ($lines && str_starts_with(trim($lines[0]), '# ')) {
                $design['headline'] = trim(substr(trim(array_shift($lines)), 2));
            }
            if (!$lines) {
                continue;
            }

            $design['blocks'][] = self::block($lines);
        }

        return $design;
    }

    private static function block(array $lines): array
    {
        $first = trim($lines[0]);

        if (count($lines) === 1 && preg_match('/^\[([^\]]+)\]\((\S+)\)$/', $first, $m)) {
            return ['type' => 'button', 'label' => $m[1], 'url' => $m[2]];
        }
        if (count($lines) === 1 && preg_match('/^([^:\[\]]{2,60}):\s*(https?:\/\/\S+)$/', $first, $m)) {
            return ['type' => 'button', 'label' => trim($m[1]), 'url' => $m[2]];
        }
        if (str_starts_with($first, '>')) {
            return ['type' => 'note', 'lines' => array_map(fn($l) => ltrim(preg_replace('/^\s*>\s?/', '', $l)), $lines)];
        }

        $dark = str_starts_with($first, '!');
        $title = ltrim($first, '!');
        if (count($lines) > 1 && preg_match('/^[A-Z0-9][A-Z0-9 &\/\-\'·.,()]*$/', $title) && preg_match('/[A-Z]{2}/', $title)) {
            $items = [];
            foreach (array_slice($lines, 1) as $line) {
                $line = trim($line);
                if (preg_match('/^(\d+)[.)]\s+(.+)$/', $line, $m)) {
                    $items[] = ['type' => 'step', 'number' => $m[1], 'text' => $m[2]];
                } elseif (preg_match('/^([^:]{1,40}):\s+(.+)$/', $line, $m) && !preg_match('/^https?$/i', $m[1])) {
                    $items[] = ['type' => 'row', 'label' => trim($m[1]), 'value' => $m[2]];
                } else {
                    $items[] = ['type' => 'line', 'text' => $line];
                }
            }

            return ['type' => 'box', 'dark' => $dark, 'title' => $title, 'items' => $items];
        }

        return ['type' => 'paragraph', 'lines' => array_map('trim', $lines)];
    }

    /**
     * Escaped HTML for one line: **bold**, [label](url), bare links; *gold italic* in headings.
     * $linkColor and $strongColor follow the block's background.
     */
    public static function inline(string $text, string $strongColor = '#151A16', string $linkColor = '#7A6128', bool $headline = false): string
    {
        $tokens = [];
        $keep = function (string $html) use (&$tokens) {
            $tokens[] = $html;

            return "\x01" . (count($tokens) - 1) . "\x02";
        };

        $text = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+|mailto:[^\s)]+|tel:[^\s)]+)\)/', fn($m) => $keep(
            // Links in the dark box are white and bold, as in the design
            '<a href="' . e($m[2]) . '" target="_blank" style="color:' . $linkColor . ';' . ($linkColor === '#FBF8EE' ? ' font-weight:bold;' : '') . ' text-decoration:underline;">' . e($m[1]) . '</a>'
        ), $text);
        $text = preg_replace_callback('/(?<![\w"])(https?:\/\/[^\s<]+[^\s<.,;:!?)])/', fn($m) => $keep(
            '<a href="' . e($m[1]) . '" target="_blank" style="color:' . $linkColor . '; text-decoration:underline; word-break:break-all;">' . e($m[1]) . '</a>'
        ), $text);

        $html = e($text);
        $html = preg_replace('/\*\*(.+?)\*\*/', '<strong style="color:' . $strongColor . ';">$1</strong>', $html);
        if ($headline) {
            $html = preg_replace('/\*(.+?)\*/', '<span style="font-style:italic; color:#8F7431;">$1</span>', $html);
        }

        return preg_replace_callback("/\x01(\d+)\x02/", fn($m) => $tokens[(int) $m[1]], $html);
    }

    /**
     * The new-lead emails keep their text from Integrations → Email; the design adds the header
     * label, and for the team the heading and preview line from the client's team email design.
     */
    public static function forLead(bool $team, array $values): array
    {
        if (!$team) {
            return ['eyebrow' => 'NEW SUBMISSION', 'preview' => "A new application for {$values['business_name']} just came in through your link."];
        }

        $locations = "{$values['number_of_locations']} location(s)";

        return [
            'eyebrow' => 'NEW SUBMISSION',
            'headline' => str_replace('*', '', $values['business_name']) . " *· {$locations}*",
            'preview' => "{$values['business_name']} ({$locations}) via {$values['affiliate_full_name']}. Same-day response required.",
        ];
    }

    /** The plain-text part of the email: the same words without the marks. */
    public static function text(array $design): string
    {
        $plain = fn(string $s) => preg_replace(['/\*\*(.+?)\*\*/', '/\*(.+?)\*/', '/\[([^\]]+)\]\(([^)]+)\)/'], ['$1', '$1', '$1 ($2)'], $s);
        $out = [];

        if ($design['headline']) {
            $out[] = $plain($design['headline']);
        }
        foreach ($design['blocks'] as $block) {
            $out[] = match ($block['type']) {
                'button' => $block['label'] . ': ' . $block['url'],
                'box' => implode("\n", array_merge([$block['title']], array_map(fn($i) => match ($i['type']) {
                    'step' => $i['number'] . '. ' . $plain($i['text']),
                    'row' => $i['label'] . ': ' . $plain($i['value']),
                    default => $plain($i['text']),
                }, $block['items']))),
                default => implode("\n", array_map($plain, $block['lines'])),
            };
        }

        return implode("\n\n", $out);
    }
}
