<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Report;

\defined('_JEXEC') || die;

/**
 * Report files in one folder: <task>-<yyyymmdd>-<hhmmss>-<token>.csv and .html. Keeps the last N per task.
 *
 * The folder is closed for visitors (.htaccess for Apache, web.config for IIS, index.html), the file names
 * contain a random token and the files are not readable by others. Reports are only handed out by the
 * plugin to super users (com_ajax), never as a direct URL.
 */
final class ReportStore
{
    /** Names that may be read: nothing else is ever opened (older reports have no token). */
    private const NAME = '~^(?<task>[a-z0-9]+)-(?<time>\d{8}-\d{6})(?:-(?<token>[a-f0-9]{16}))?\.(?<ext>csv|html)$~';

    public function __construct(private string $dir)
    {
    }

    /**
     * Whether a path is absolute (/home/..., C:\...), and has no .. in it.
     */
    public static function isAbsolutePath(string $path): bool
    {
        return $path !== '' && preg_match('~^(?:/|[A-Za-z]:[\\\\/])~', $path) === 1 && !preg_match('~(?:^|[\\\\/])\.\.(?:[\\\\/]|$)~', $path);
    }

    public function dir(): string
    {
        return $this->dir;
    }

    /**
     * Saves a report and removes old ones.
     *
     * @param   string  $task   Task name (letters and digits).
     * @param   string  $csv    CSV content.
     * @param   string  $html   HTML content.
     * @param   int     $keep   Number of reports to keep for this task (at least 1).
     * @param   int     $time   Unix time of the report.
     * @param   string  $token  Random part of the file name (16 hex characters); made when empty.
     * @param   array   $meta   What the list in the task form shows: transformation, target, mode (kept next to the report).
     *
     * @return  string  Name of the report without extension.
     *
     * @throws  \RuntimeException  When the folder cannot be made or written to.
     */
    public function save(string $task, string $csv, string $html, int $keep, int $time, string $token = '', array $meta = []): string
    {
        $task = preg_replace('~[^a-z0-9]~', '', strtolower($task));

        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('The report folder cannot be made: ' . $this->dir);
        }

        if (!is_writable($this->dir)) {
            throw new \RuntimeException('The report folder is not writable: ' . $this->dir);
        }

        $this->protect();

        $token = preg_match('~^[a-f0-9]{16}$~', $token) ? $token : bin2hex(random_bytes(8));
        $name  = $task . '-' . gmdate('Ymd-His', $time) . '-' . $token;

        foreach (['csv' => $csv, 'html' => $html] as $ext => $content) {
            $path = $this->dir . '/' . $name . '.' . $ext;

            if (file_put_contents($path, $content) === false) {
                throw new \RuntimeException('The report cannot be written: ' . $path);
            }

            @chmod($path, 0640);
        }

        @file_put_contents($this->dir . '/' . $name . '.json', (string) json_encode($meta));
        @chmod($this->dir . '/' . $name . '.json', 0640);

        $this->prune($task, max(1, $keep));

        return $name;
    }

    /**
     * Checks a saved report: the files exist, the CSV is not empty and has the expected number of rows (the header not counted).
     *
     * @throws  \RuntimeException  When something is wrong.
     */
    public function verify(string $name, int $expectedRows): void
    {
        $csv = $this->dir . '/' . $name . '.csv';

        if (!is_file($this->dir . '/' . $name . '.html') || !is_file($csv) || (int) filesize($csv) === 0) {
            throw new \RuntimeException('The report was not saved completely: ' . $name);
        }

        $handle = fopen($csv, 'rb');
        $count  = -1; // the header

        while ($handle !== false && fgetcsv($handle, 0, ';', '"', '') !== false) {
            $count++;
        }

        if ($handle !== false) {
            fclose($handle);
        }

        if ($count !== $expectedRows) {
            throw new \RuntimeException('The report has ' . $count . ' rows, expected ' . $expectedRows . ': ' . $name);
        }
    }

    /**
     * Puts the files in the folder that keep visitors out, also in a folder that was made earlier.
     */
    public function protect(): void
    {
        $files = [
            '.htaccess'  => "Require all denied\nDeny from all\n",
            'web.config' => '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' . "\n",
            'index.html' => '<!DOCTYPE html><title></title>',
        ];

        foreach ($files as $name => $content) {
            if (!is_file($this->dir . '/' . $name)) {
                @file_put_contents($this->dir . '/' . $name, $content);
                @chmod($this->dir . '/' . $name, 0640);
            }
        }
    }

    /**
     * Reports of a task, newest first.
     *
     * @return  string[]  Names without extension.
     */
    public function list(string $task): array
    {
        $names = [];

        foreach (glob($this->dir . '/' . preg_replace('~[^a-z0-9]~', '', strtolower($task)) . '-*.html') ?: [] as $file) {
            $names[] = basename($file, '.html');
        }

        rsort($names);

        return $names;
    }

    /**
     * The settings of the run of a report (transformation, target, mode); empty for reports without them.
     *
     * @param   string  $name  Name of the report without extension.
     */
    public function meta(string $name): array
    {
        if (!preg_match(self::NAME, $name . '.csv')) {
            return [];
        }

        $path = $this->dir . '/' . $name . '.json';
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return \is_array($data) ? $data : [];
    }

    /**
     * Reads a report file by the name in a link. Returns null for everything that is not a report of this store.
     *
     * @param   string  $file  File name with extension.
     */
    public function read(string $file): ?string
    {
        if (!preg_match(self::NAME, $file)) {
            return null;
        }

        $path = $this->dir . '/' . $file;

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    private function prune(string $task, int $keep): void
    {
        foreach (\array_slice($this->list($task), $keep) as $name) {
            @unlink($this->dir . '/' . $name . '.csv');
            @unlink($this->dir . '/' . $name . '.html');
            @unlink($this->dir . '/' . $name . '.json');
        }
    }
}
