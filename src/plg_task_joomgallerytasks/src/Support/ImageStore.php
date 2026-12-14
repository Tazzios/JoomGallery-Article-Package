<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Support;

\defined('_JEXEC') || die;

/**
 * The JoomGallery images and categories.
 */
interface ImageStore
{
    /**
     * created: the creation date and time (UTC, 'Y-m-d H:i:s'), empty when unknown.
     *
     * @return array<int, array{id: int, catid: int, filename: string, published: int, title?: string, created?: string}>
     */
    public function images(): array;

    /**
     * @return array<int, array{id: int, parent_id: int, path: string}>
     */
    public function categories(): array;

    /**
     * Sets published = 0 for these images.
     *
     * @param   int[]  $ids  Image IDs.
     */
    public function unpublish(array $ids): void;
}
