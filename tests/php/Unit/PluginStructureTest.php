<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks that the task plugin follows the Joomla 5/6 extension structure
 * and that its forms and language files are complete.
 */
final class PluginStructureTest extends TestCase
{
    private const ROOT    = __DIR__ . '/../../../src/plg_task_joomgallerytasks';
    private const ELEMENT = 'plg_task_joomgallerytasks';
    private const TASKS   = [
        'joomgallery.convertlinks'    => ['convertlinks', 'TASK_CONVERTLINKS'],
        'joomgallery.unpublishunused' => ['unpublishunused', 'TASK_UNPUBLISHUNUSED'],
    ];

    public static function languageProvider(): array
    {
        return ['en-GB' => ['en-GB'], 'nl-NL' => ['nl-NL'], 'de-DE' => ['de-DE']];
    }

    public function testManifestUsesNamespaceAndServiceProvider(): void
    {
        $manifest = simplexml_load_file(self::ROOT . '/joomgallerytasks.xml');

        $this->assertSame('plugin', (string) $manifest['type']);
        $this->assertSame('task', (string) $manifest['group']);
        $this->assertSame('Tazzios\Plugin\Task\JoomGalleryTasks', (string) $manifest->namespace);
        $this->assertSame('src', (string) $manifest->namespace['path']);
        $this->assertSame('services', (string) $manifest->files->xpath('folder[@plugin="joomgallerytasks"]')[0]);
        $this->assertFileExists(self::ROOT . '/src/Extension/JoomGalleryTasks.php');

        $provider = file_get_contents(self::ROOT . '/services/provider.php');
        $this->assertStringContainsString('use Tazzios\Plugin\Task\JoomGalleryTasks\Extension\JoomGalleryTasks;', $provider);
        $this->assertStringContainsString("getPlugin('task', 'joomgallerytasks')", $provider);
        $this->assertStringContainsString('setDatabase(', $provider);
    }

    public function testEveryFileOfTheManifestExists(): void
    {
        $manifest = simplexml_load_file(self::ROOT . '/joomgallerytasks.xml');

        foreach ($manifest->files->folder as $folder) {
            $this->assertDirectoryExists(self::ROOT . '/' . $folder);
        }

        foreach ($manifest->languages->language as $language) {
            $this->assertFileExists(self::ROOT . '/language/' . $language);
        }
    }

    public function testTasksAreRegisteredWithAFormAndAMethod(): void
    {
        $code = file_get_contents(self::ROOT . '/src/Extension/JoomGalleryTasks.php');

        foreach (self::TASKS as $name => [$form, $prefix]) {
            $this->assertStringContainsString("'" . $name . "' =>", $code);
            $this->assertStringContainsString("'PLG_TASK_JOOMGALLERYTASKS_" . $prefix . "'", $code);
            $this->assertStringContainsString("'form'            => '" . $form . "'", $code);
            $this->assertFileExists(self::ROOT . '/forms/' . $form . '.xml');
            $this->assertStringContainsString('joomgallery', $name, 'name with "joomgallery" shows up in the JoomGallery task list');

            preg_match("/'" . preg_quote($name, '/') . "' => \[.*?'method'\s*=> '(\w+)'/s", $code, $m);
            $this->assertNotEmpty($m, 'method of ' . $name);
            $this->assertStringContainsString('private function ' . $m[1] . '(ExecuteTaskEvent $event)', $code);
        }
    }

    public function testFormsAreValidAndLabelsAreUnique(): void
    {
        foreach (self::TASKS as [$form]) {
            $xml = simplexml_load_file(self::ROOT . '/forms/' . $form . '.xml');
            $this->assertNotFalse($xml);

            $names = array_map('strval', $xml->xpath('//field/@name'));
            $this->assertContains('write', $names, $form . ' has the write to database option');
            $this->assertNotContains('dry_run', $names);
            $this->assertNotContains('backup', $names, 'no back-up option: the CSV has the SQL to undo');
            $this->assertSame(\count($names), \count(array_unique($names)), 'field names in ' . $form . ' are unique');

            $write = $xml->xpath('//field[@name="write"]')[0];
            $this->assertSame('0', (string) $write['default'], 'write to database is off by default');
            $this->assertSame('write', $names[\count($names) - 1], 'the switch is the last field');
            $this->assertSame('write_note', $names[\count($names) - 2], 'with the warning above it');
        }
    }

    #[DataProvider('languageProvider')]
    public function testEveryLanguageKeyExists(string $tag): void
    {
        $file    = self::ROOT . '/language/' . $tag . '/' . self::ELEMENT;
        $strings = parse_ini_file($file . '.ini', false, INI_SCANNER_RAW);
        $sys     = parse_ini_file($file . '.sys.ini', false, INI_SCANNER_RAW);
        $this->assertNotFalse($strings, 'ini parses');
        $this->assertNotFalse($sys, 'sys ini parses');

        $code = file_get_contents(self::ROOT . '/joomgallerytasks.xml');

        foreach (['src', 'forms'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $code .= file_get_contents($f->getPathname());
            }
        }

        preg_match_all('/\bPLG_TASK_JOOMGALLERYTASKS_[A-Z0-9_]+/', $code, $keys);
        $this->assertNotEmpty($keys[0]);

        foreach (array_unique($keys[0]) as $key) {
            // Task titles and descriptions are the constant prefix + _TITLE / _DESC
            if (\in_array($key, ['PLG_TASK_JOOMGALLERYTASKS_' . 'TASK_CONVERTLINKS', 'PLG_TASK_JOOMGALLERYTASKS_TASK_UNPUBLISHUNUSED'], true)) {
                $this->assertArrayHasKey($key . '_TITLE', $sys, $key . '_TITLE in sys.ini');
                $this->assertArrayHasKey($key . '_DESC', $sys, $key . '_DESC in sys.ini');
                continue;
            }

            $this->assertTrue(isset($strings[$key]) || isset($sys[$key]), $key . ' missing in ' . $tag);
        }
    }

    public function testShowonPointsToAFieldOfTheSameForm(): void
    {
        foreach (self::TASKS as [$form]) {
            $xml   = simplexml_load_file(self::ROOT . '/forms/' . $form . '.xml');
            $names = array_map('strval', $xml->xpath('//field/@name'));

            foreach ($xml->xpath('//field[@showon]') as $field) {
                preg_match_all('/([A-Za-z0-9_]+):/', (string) $field['showon'], $m);
                $this->assertNotEmpty($m[1], (string) $field['name'] . ' has a readable showon');

                foreach ($m[1] as $target) {
                    $this->assertContains($target, $names, 'showon of ' . $field['name'] . ' in ' . $form . ' names a field that exists');
                }
            }
        }
    }

    #[DataProvider('languageProvider')]
    public function testLanguageStringsHaveNoEscapedQuotes(string $tag): void
    {
        foreach (['.ini', '.sys.ini'] as $ext) {
            $text = file_get_contents(self::ROOT . '/language/' . $tag . '/' . self::ELEMENT . $ext);

            $this->assertStringNotContainsString('_QQ_', $text, $tag . $ext . ' has no _QQ_');
            $this->assertStringNotContainsString('\"', $text, $tag . $ext . ' has no escaped double quotes: use single quotes');
        }
    }

    public function testAllLanguagesHaveTheSameKeys(): void
    {
        $keys = [];

        foreach (['en-GB', 'nl-NL', 'de-DE'] as $tag) {
            foreach (['.ini', '.sys.ini'] as $ext) {
                $ini = parse_ini_file(self::ROOT . '/language/' . $tag . '/' . self::ELEMENT . $ext, false, INI_SCANNER_RAW);
                $k   = array_keys($ini);
                sort($k);
                $keys[$ext][$tag] = $k;
            }
        }

        foreach ($keys as $ext => $byTag) {
            $this->assertSame($byTag['en-GB'], $byTag['nl-NL'], 'nl-NL keys of ' . $ext);
            $this->assertSame($byTag['en-GB'], $byTag['de-DE'], 'de-DE keys of ' . $ext);
        }
    }

    public function testMigrate3IsGoneAndJoomGallery3IsATransformation(): void
    {
        $code = file_get_contents(self::ROOT . '/src/Extension/JoomGalleryTasks.php');

        $this->assertStringNotContainsString('migrate3', $code);
        $this->assertStringNotContainsString('skeleton', $code);
        $this->assertFileDoesNotExist(self::ROOT . '/forms/migrate3.xml');

        $xml  = simplexml_load_file(self::ROOT . '/forms/convertlinks.xml');
        $opts = array_map('strval', $xml->xpath('//field[@name="transformation"]/option/@value'));
        $this->assertSame(['path2id', 'id2path', 'jg3tojg4'], $opts);
        $this->assertSame([], $xml->xpath('//field[@name="direction"]'), 'direction is now called transformation');
    }
    public function testClassesWithoutJoomlaDoNotUseJoomlaClasses(): void
    {
        foreach (['Support', 'Catalog', 'Scanner', 'Converter', 'Task'] as $dir) {
            foreach (glob(self::ROOT . '/src/' . $dir . '/*.php') as $file) {
                $this->assertStringNotContainsString('use Joomla\\', file_get_contents($file), basename($file) . ' must not need Joomla');
            }
        }
    }

    public function testOnlyTheJoomlaAdaptersTouchTheDatabase(): void
    {
        foreach (['Support', 'Catalog', 'Scanner', 'Converter', 'Task'] as $dir) {
            foreach (glob(self::ROOT . '/src/' . $dir . '/*.php') as $file) {
                foreach (['insertObject', 'setQuery', 'transactionStart'] as $call) {
                    $this->assertStringNotContainsString($call, file_get_contents($file), basename($file));
                }
            }
        }
    }

    public function testNewTasksStartOnManual(): void
    {
        $code = file_get_contents(self::ROOT . '/src/Extension/JoomGalleryTasks.php');

        $this->assertStringContainsString("'onContentPrepareForm' => 'prepareTaskForm'", $code);
        $this->assertStringContainsString("setFieldAttribute('rule-type', 'default', 'manual', 'execution_rules')", $code);
        $this->assertMatchesRegularExpression('~\$id === 0~', $code, 'only new tasks get the default');
    }

    public function testFormsUseTheColumnListInsteadOfAScope(): void
    {
        foreach (['convertlinks', 'unpublishunused'] as $form) {
            $xml = file_get_contents(self::ROOT . '/forms/' . $form . '.xml');

            $this->assertStringContainsString('type="Textcolumns"', $xml, $form);
            $this->assertStringContainsString('addfieldprefix="Tazzios\Plugin\Task\JoomGalleryTasks\Field"', $xml, $form);
            $this->assertStringNotContainsString('name="scope"', $xml, $form);
        }

        $this->assertFileExists(self::ROOT . '/src/Field/TextcolumnsField.php');
        $this->assertStringContainsString('value="tag"', file_get_contents(self::ROOT . '/forms/convertlinks.xml'));
    }

    public function testTasksMadeBeforeTheColumnListStillWork(): void
    {
        $code = file_get_contents(self::ROOT . '/src/Support/LegacyParams.php');

        $this->assertStringContainsString("['articles', 'content_fields', 'database']", $code);
    }

    public function testByReferenceDatabaseMethodsGetAVariable(): void
    {
        // insertObject() and updateObject() take the object by reference: an inline (object) [...] is a fatal error
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 3) . '/src/plg_task_joomgallerytasks/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $this->assertDoesNotMatchRegularExpression('~(?:insert|update)Object\s*\([^;]*\(object\)~s', (string) file_get_contents($file->getPathname()), $file->getFilename());
        }
    }
}
