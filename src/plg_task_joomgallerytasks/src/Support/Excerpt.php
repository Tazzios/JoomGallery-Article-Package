<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Support;

\defined('_JEXEC') || die;

/**
 * Short pieces of a text around a change, for the log.
 */
final class Excerpt
{
    /**
     * The same window of the old and the new text, around the first difference.
     *
     * @param   string  $before  Old text.
     * @param   string  $after   New text.
     * @param   int     $width   Bytes per excerpt (about).
     *
     * @return  array{0: string, 1: string}
     */
    public static function around(string $before, string $after, int $width = 120): array
    {
        $prefix = 0;
        $max    = min(\strlen($before), \strlen($after));

        while ($prefix < $max && $before[$prefix] === $after[$prefix]) {
            $prefix++;
        }

        $start = max(0, $prefix - (int) ($width / 4));

        return [self::cut($before, $start, $width), self::cut($after, $start, $width)];
    }

    /**
     * Only the part that changed: what is left when the start and the end that both texts share are taken off,
     * widened to whole words (up to a space, quote, bracket or =).
     *
     * @return  array{0: string, 1: string}  The old and the new part.
     */
    public static function changed(string $before, string $after): array
    {
        if ($before === $after) {
            return ['', ''];
        }

        $max    = min(\strlen($before), \strlen($after));
        $prefix = 0;

        while ($prefix < $max && $before[$prefix] === $after[$prefix]) {
            $prefix++;
        }

        // Back to the start of a multi-byte character
        while ($prefix > 0 && (\ord($before[$prefix]  ?? "\0") & 0xC0) === 0x80) {
            $prefix--;
        }

        $suffix = 0;
        $max   -= $prefix;

        while ($suffix < $max && $before[\strlen($before) - 1 - $suffix] === $after[\strlen($after) - 1 - $suffix]) {
            $suffix++;
        }

        while ($suffix > 0 && (\ord($before[\strlen($before) - $suffix]) & 0xC0) === 0x80) {
            $suffix--;
        }

        // Whole words: a shared letter at the edge (index.php and images/...) is not cut off
        $edge = static fn (string $c): bool => $c === '' || strpbrk($c, " \t\r\n\"'<>{}=|,;()") !== false;

        while ($prefix > 0 && !$edge($before[$prefix - 1])) {
            $prefix--;
        }

        while ($suffix > 0 && !$edge($before[\strlen($before) - $suffix])) {
            $suffix--;
        }

        return [substr($before, $prefix, \strlen($before) - $prefix - $suffix), substr($after, $prefix, \strlen($after) - $prefix - $suffix)];
    }

    private static function cut(string $text, int $start, int $width): string
    {
        // Do not cut inside a multi-byte character
        $piece = mb_strcut($text, $start, $width, 'UTF-8');
        $piece = preg_replace('~\s+~', ' ', $piece);

        return ($start > 0 ? '…' : '') . $piece . ($start + $width < \strlen($text) ? '…' : '');
    }
}
