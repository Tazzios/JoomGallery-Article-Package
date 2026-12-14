<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Report;

\defined('_JEXEC') || die;

/**
 * Shows the change between two texts: HTML with the removed part in <del> and the added part in <ins>,
 * with some text around it.
 */
final class DiffMark
{
    /**
     * @param   string  $before   Old text.
     * @param   string  $after    New text.
     * @param   int     $context  Characters of context before and after the change.
     *
     * @return  array{0: string, 1: string}  HTML of the old and the new text (escaped).
     */
    public static function mark(string $before, string $after, int $context = 60): array
    {
        $b = preg_split('//u', $before, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $a = preg_split('//u', $after, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $max    = min(\count($b), \count($a));
        $prefix = 0;

        while ($prefix < $max && $b[$prefix] === $a[$prefix]) {
            $prefix++;
        }

        $suffix = 0;

        while ($suffix < $max - $prefix && $b[\count($b) - 1 - $suffix] === $a[\count($a) - 1 - $suffix]) {
            $suffix++;
        }

        return [self::build($b, $prefix, $suffix, $context, 'del'), self::build($a, $prefix, $suffix, $context, 'ins')];
    }

    private static function build(array $chars, int $prefix, int $suffix, int $context, string $tag): string
    {
        $total  = \count($chars);
        $start  = max(0, $prefix - $context);
        $end    = min($total, $total - $suffix + $context);
        $head   = \array_slice($chars, $start, $prefix - $start);
        $middle = \array_slice($chars, $prefix, $total - $suffix - $prefix);
        $tail   = \array_slice($chars, $total - $suffix, $end - ($total - $suffix));

        $esc = static fn (array $c): string => htmlspecialchars(implode('', $c), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return ($start > 0 ? '…' : '') . $esc($head)
            . ($middle ? '<' . $tag . '>' . $esc($middle) . '</' . $tag . '>' : '')
            . $esc($tail) . ($end < $total ? '…' : '');
    }
}
