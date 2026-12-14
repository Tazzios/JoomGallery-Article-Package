<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Report;

\defined('_JEXEC') || die;

/**
 * Makes a CSV file and an HTML page of the rows of a report.
 *
 * A row is an array with the keys of $columns. The columns "before" and "after" (if present) are shown
 * as a marked change in the HTML and in full in the CSV.
 */
final class ReportRenderer
{
    /**
     * @param   array<int, array<string, scalar|null>>  $rows     Report rows.
     * @param   array<string, string>                   $columns  Key => heading (translated).
     *
     * @return  string  UTF-8 with BOM, separated by ; (opens in Excel), with quotes where needed.
     */
    public static function csv(array $rows, array $columns): string
    {
        $lines = [self::csvLine(array_values($columns))];

        foreach ($rows as $row) {
            $cells = [];

            foreach (array_keys($columns) as $key) {
                $cells[] = (string) ($row[$key] ?? '');
            }

            $lines[] = self::csvLine($cells);
        }

        return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
    }

    /**
     * @param   string[]  $cells  The values.
     */
    private static function csvLine(array $cells): string
    {
        return implode(';', array_map(static function (string $cell): string {
            // A cell that a spreadsheet would read as a formula is made a text
            if ($cell !== '' && strpbrk($cell[0], "=+-@\t\r") !== false) {
                $cell = "'" . $cell;
            }

            return '"' . str_replace('"', '""', $cell) . '"';
        }, $cells));
    }

    /** Stands for the link to the CSV in the HTML summary; the plugin puts the secure link there when the page is opened. */
    public const CSV_PLACEHOLDER = '__CSV_URL__';

    /**
     * A short summary page: the settings, the totals, a small table per column or section, a few examples,
     * and a link to the full CSV report.
     *
     * @param   string                                                                  $title    Title.
     * @param   array<int|string, string>                                               $lines    Under the title: label => value is one setting per line, a plain entry is a sentence.
     * @param   array<string, scalar>                                                   $totals   Label => number or text.
     * @param   array<int, array{title: string, headings: string[], rows: array<int, array<int, scalar|array{text: string, href: string}>>}>  $tables  Small tables; a cell can be a link.
     * @param   array<string, array<int, array{key: string, before: string, after: string}>>  $samples  Examples per column (label => examples), shown with the changes marked.
     * @param   string                                                                  $csvLabel Text of the link to the CSV.
     */
    public static function summary(string $title, array $lines, array $totals, array $tables, array $samples, string $csvLabel): string
    {
        $e    = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . $e($title) . '</title><style>'
            . 'body{font:14px/1.4 system-ui,sans-serif;margin:1.5rem;max-width:70rem}table{border-collapse:collapse;margin:.5rem 0 1rem}'
            . 'th,td{border:1px solid #ccc;padding:4px 8px;vertical-align:top;text-align:left}th{background:#eee}'
            . 'code{white-space:pre-wrap;word-break:break-all}del{background:#fdd;text-decoration:none}ins{background:#dfd;text-decoration:none}'
            . '.btn{display:inline-block;padding:.4rem .8rem;background:#2a69b8;color:#fff;border-radius:.25rem;text-decoration:none}'
            . '</style></head><body><h1>' . $e($title) . '</h1>';

        // A string key is a setting (one per line); a number is a plain sentence
        $settings = '';

        foreach ($lines as $label => $line) {
            if (\is_string($label)) {
                $settings .= '<tr><th>' . $e($label) . '</th><td>' . $e($line) . '</td></tr>';
            }
            else {
                if ($settings !== '') {
                    $html .= '<table><tbody>' . $settings . '</tbody></table>';
                    $settings = '';
                }

                $html .= '<p>' . $e($line) . '</p>';
            }
        }

        if ($settings !== '') {
            $html .= '<table><tbody>' . $settings . '</tbody></table>';
        }

        $html .= '<p><a class="btn" href="' . self::CSV_PLACEHOLDER . '">' . $e($csvLabel) . '</a></p>';

        if ($totals) {
            $html .= '<table><tbody>';

            foreach ($totals as $label => $value) {
                $html .= '<tr><th>' . $e((string) $label) . '</th><td>' . $e((string) $value) . '</td></tr>';
            }

            $html .= '</tbody></table>';
        }

        foreach ($tables as $table) {
            if (!$table['rows']) {
                continue;
            }

            $html .= '<h2>' . $e($table['title']) . '</h2><table><thead><tr>';

            foreach ($table['headings'] as $heading) {
                $html .= '<th>' . $e($heading) . '</th>';
            }

            $html .= '</tr></thead><tbody>';

            foreach ($table['rows'] as $row) {
                $html .= '<tr>';

                foreach ($row as $cell) {
                    // A cell can be a link: ['text' => ..., 'href' => ...]
                    if (\is_array($cell)) {
                        $html .= '<td><a href="' . $e((string) $cell['href']) . '" target="_blank" rel="noopener">' . $e((string) $cell['text']) . '</a></td>';
                    }
                    else {
                        $html .= '<td>' . $e((string) $cell) . '</td>';
                    }
                }

                $html .= '</tr>';
            }

            $html .= '</tbody></table>';
        }

        foreach ($samples as $label => $examples) {
            if (!$examples) {
                continue;
            }

            $html .= '<h3>' . $e((string) $label) . '</h3>';

            foreach ($examples as $example) {
                [$before, $after] = DiffMark::mark($example['before'], $example['after']);

                $html .= '<p>' . $e($example['key']) . '<br><code>' . $before . '</code><br><code>' . $after . '</code></p>';
            }
        }

        return $html . '</body></html>';
    }
}
