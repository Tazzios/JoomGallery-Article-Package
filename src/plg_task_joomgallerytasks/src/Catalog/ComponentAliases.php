<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Catalog;

\defined('_JEXEC') || die;

/**
 * Readable names for extensions, by the first word of their table names (#__jevents_vevent: jevents).
 * Only names that are certain; everything else is shown as its table prefix (#__name_*). Add more here.
 */
final class ComponentAliases
{
    public const NAMES = [
        'jevents'      => 'JEvents',
        'jdownloads'   => 'jDownloads',
        'k2'           => 'K2',
        'rsform'       => 'RSForm!',
        'acymailing'   => 'AcyMailing',
        'icagenda'     => 'iCagenda',
        'hikashop'     => 'HikaShop',
        'virtuemart'   => 'VirtueMart',
        'easyblog'     => 'EasyBlog',
        'phocagallery' => 'Phoca Gallery',
        'phocadownload' => 'Phoca Download',
    ];

    /**
     * Label of a group: a readable name when known, else the component element or the table prefix.
     *
     * @param   string   $segment  First word of the table names.
     * @param   ?string  $element  Element of the installed component (com_xyz), when there is one.
     */
    public static function label(string $segment, ?string $element): string
    {
        if (isset(self::NAMES[$segment])) {
            return self::NAMES[$segment] . ' (#__' . $segment . '_*)';
        }

        return $element ?? ('#__' . $segment . '_*');
    }
}
