<?php

namespace modules\files\components;

use yii\base\Widget;
use yii\helpers\Html;

class PictureImgWidget extends Widget
{
    /** @var array */
    public $width;

    /** @var string */
    public $src;
    /** @var string */
    public $alt;
    /** @var string */
    public $title;

    /** @var string */
    public $classImg;
    /** @var string */
    public $height = null;
    public $storage;
    public bool $productImage = false;
    private bool $useProductPath = false;
    private ?string $productImageVersion = null;

    /**
     * @return string|null
     */
    #[\Override]
    public function run(): ?string
    {
        if (!is_array($this->width)) {
            return null;
        }

        $module = \Yii::$app->getModule('files');
        if (!$module instanceof \modules\files\Module) {
            throw new \yii\base\InvalidConfigException('Files module is not configured.');
        }
        $this->storage = $module->getStorage();
        if ($this->productImage) {
            $candidate = $module->getProductStorage();
            $originalKey = $candidate->originalKey($this->src, '');
            $info = $candidate instanceof \modules\files\storage\MinioStorage
                ? $candidate->productOriginalInfo($originalKey) : null;
            if ($info !== null || (!$candidate instanceof \modules\files\storage\MinioStorage && $candidate->has($originalKey))) {
                $this->storage = $candidate;
                $this->useProductPath = true;
                $this->productImageVersion = $info['sourceHash'] ?? null;
            }
        }

        $originalKey = $this->useProductPath
            ? $this->storage->originalKey($this->src, '')
            : 'originals' . DIRECTORY_SEPARATOR . basename($this->src);

        if ($this->storage->has($originalKey)) {
            $type = $this->storage->mime($originalKey);

            $sourceWebp = $this->renderSource($this->width, 'image/webp');
            $sourceJpeg = $this->renderSource($this->width, $type);
            $image = ImgWidget::widget([
                    'src' => $this->src,
                    'width' => end($this->width),
                    'class' => $this->classImg,
                    'alt' => $this->alt,
                    'title' => $this->title,
                    'productImage' => $this->productImage,
            ]);

            return Html::tag('picture', $sourceWebp . $sourceJpeg . $image, []);
        }

        return null;
    }

    private function renderSource(array $width, $type): string
    {
        $result = '';
        $is_webp = $type == 'image/webp';

        foreach ($width as $widthMediaQuery => $widthValue) {
            $url = $this->resolvePreviewUrl($type, $widthValue, $is_webp);
            $url2x = $this->resolvePreviewUrl($type, ($widthValue * 2), $is_webp);

            $result .= ($url !== null && $url2x !== null) ? Html::tag('source', '', [
                    'type' => $type,
                    'media' => $widthMediaQuery,
                    'srcset' => "{$url} 1x, {$url2x} 2x",
            ]) : null;
        }

        return $result;
    }

    private function resolvePreviewUrl(string $type, int $width, bool $webp): ?string
    {
        $filename = $this->useProductPath ? $this->src : basename($this->src);
        $key = $this->storage->previewKey($filename, $type, $width, $webp);
        if ($this->storage->has($key)) {
            return $this->versionedUrl($this->storage->publicUrl($key));
        }
        if ($this->useProductPath && $this->storage instanceof \modules\files\storage\MinioStorage) {
            $key = $this->storage->importPreviewKey($filename, $type, $width, $webp);
            if ($this->storage->has($key)) {
                return $this->versionedUrl($this->storage->publicUrl($key));
            }
            $module = \Yii::$app->getModule('files');
            if (!$module instanceof \modules\files\Module) {
                throw new \yii\base\InvalidConfigException('Files module is not configured.');
            }
            $legacy = $module->getStorage();
            $key = $legacy->previewKey(basename($this->src), $type, $width, $webp);
            if ($legacy->has($key)) {
                return $this->versionedUrl($legacy->publicUrl($key));
            }
        }
        return null;
    }

    private function versionedUrl(?string $url): ?string
    {
        if ($url === null || $this->productImageVersion === null) {
            return $url;
        }
        return $url . (str_contains($url, '?') ? '&' : '?') . 'v=' . rawurlencode($this->productImageVersion);
    }
}
