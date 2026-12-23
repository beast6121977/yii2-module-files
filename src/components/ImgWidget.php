<?php

namespace modules\files\components;

use yii\base\Widget;
use yii\helpers\Html;

class ImgWidget extends Widget
{
    /** @var int */
    public $width;

    /** @var string */
    public $src;
    /** @var string */
    public $alt;
    /** @var string */
    public $title;

    /** @var string */
    public $classImg;
    public bool $productImage = false;

    /**
     * @return string|null
     */
    #[\Override]
    public function run(): ?string
    {
        $module = \Yii::$app->getModule('files');
        if (!$module instanceof \modules\files\Module) {
            throw new \yii\base\InvalidConfigException('Files module is not configured.');
        }
        $storage = $module->getStorage();
        $src = '/img/no-photo.svg';
        $fileName = basename($this->src);
        $productImageVersion = null;
        if ($this->productImage) {
            $candidate = $module->getProductStorage();
            $originalKey = $candidate->originalKey($this->src, '');
            $info = $candidate instanceof \modules\files\storage\MinioStorage
                ? $candidate->productOriginalInfo($originalKey) : null;
            if ($info !== null || (!$candidate instanceof \modules\files\storage\MinioStorage && $candidate->has($originalKey))) {
                $storage = $candidate;
                $fileName = $this->src;
                $productImageVersion = $info['sourceHash'] ?? null;
            }
        }

        $previewKey = $storage->previewKey($fileName, 'image/webp', $this->width, true);
        $previewExists = $storage->has($previewKey);
        if (!$previewExists && $fileName === $this->src && $storage instanceof \modules\files\storage\MinioStorage) {
            $previewKey = $storage->importPreviewKey($fileName, 'image/webp', $this->width, true);
            $previewExists = $storage->has($previewKey);
        }
        if ($this->productImage && $fileName === $this->src && !$previewExists) {
            $legacyStorage = $module->getStorage();
            $legacyKey = $legacyStorage->previewKey(basename($this->src), 'image/webp', $this->width, true);
            if ($legacyStorage->has($legacyKey)) {
                $storage = $legacyStorage;
                $fileName = basename($this->src);
                $previewKey = $legacyKey;
                $previewExists = true;
            }
        }
        if ($previewExists) {
            $src = $storage->publicUrl($previewKey);
        } else {
            $originalKey = $storage->originalKey($fileName, '');

            if ($storage->has($originalKey)) {
                $type = $storage->mime($originalKey);
                $previewKey = $storage->previewKey($fileName, $type, $this->width, false);
                if (!$storage->has($previewKey) && $fileName === $this->src && $storage instanceof \modules\files\storage\MinioStorage) {
                    $previewKey = $storage->importPreviewKey($fileName, $type, $this->width, false);
                }

                if ($storage->has($previewKey)) {
                    $src = $storage->publicUrl($previewKey);
                }
            }
        }

        if ($productImageVersion !== null && $src !== '/img/no-photo.svg') {
            $src .= (str_contains($src, '?') ? '&' : '?') . 'v=' . rawurlencode($productImageVersion);
        }

        return Html::img($src, [
            'class' => $this->classImg,
            'alt' => $this->alt,
            'title' => $this->title,
            'itemprop' => 'image',
            'loading' => 'lazy',
        ]);
    }
}
