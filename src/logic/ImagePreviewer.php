<?php


namespace modules\files\logic;

use modules\files\components\SimpleImage;
use modules\files\models\File;
use Yii;
use yii\base\ErrorException;

class ImagePreviewer
{

    protected $model;
    protected $width;
    protected $webp;
    protected $fileName;
    protected $fileNameWebp;

    /**
     * ImagePreviewer constructor.
     * @param File $model
     * @param int $width
     * @param bool $webp
     * @throws ErrorException
     */
    public function __construct(File $model, int $width, $webp = false)
    {
        $this->model = $model;
        $this->width = $width;
        $this->webp = $webp;

        if (!$this->model->isImage() && !$this->model->isVideo())
            throw new ErrorException('File is not an image or video.');
    }

    /**
     * @return string|null
     * @throws \ErrorException
     * @throws \yii\base\InvalidConfigException
     */
    public function getUrl()
    {
        if (Yii::$app->getModule('files')->storageDriver === 'minio') {
            return $this->getMinioUrl();
        }

        $filePath = $this->model->makeNameWithSize($this->model->filename, $this->width, $this->webp);
        $storagePath = Yii::$app->getModule('files')->storageFullPath. DIRECTORY_SEPARATOR . $filePath;

        $cachePath = Yii::$app->getModule('files')->cacheFullPath;
        $name = $cachePath . DIRECTORY_SEPARATOR . $filePath;

        if (!file_exists($name)) {
            if ($this->model->isSvg()) return $this->model->getRootPath();

            $jpegName = $this->model->makeNameWithSize($this->model->filename, $this->width);
            $webpName = $this->model->makeNameWithSize($this->model->filename, $this->width, true);

            $this->fileName = $cachePath . DIRECTORY_SEPARATOR . $jpegName;
            $this->fileNameWebp = $cachePath . DIRECTORY_SEPARATOR . $webpName;

            $this->prepareFolder();

            $sourceImagePath = $this->model->rootPath;
            if ($this->model->isVideo()) {
                $sourceImagePath = $this->fileName . '.jpeg';
                if (!is_file($sourceImagePath))
                    Yii::createObject(VideoFrameExtractor::class, [
                        $this->model->rootPath,
                        $sourceImagePath
                    ])->extract();
            }

            if (file_exists($sourceImagePath)) {
                if (!$this->webp) {
                    if (!is_file($this->fileName) || filesize($this->fileName) == 0)
                        $this->createPreview($sourceImagePath, $this->model->getWatermarkPath());
                } else {
                    if ($this->webp && !file_exists($this->fileNameWebp)) {
                        $ext = strtolower(pathinfo($sourceImagePath, PATHINFO_EXTENSION));
                        $isTransparentSource = in_array($ext, ['webp', 'png'], true)
                            || in_array($this->model->content_type ?? '', ['image/webp', 'image/png'], true);

                        if ($isTransparentSource && !$this->model->isVideo()) {
                            $this->createPreviewWebpFromSource($sourceImagePath, $this->model->getWatermarkPath());
                        } else {
                            $this->createPreviewWebp($sourceImagePath, $this->model->getWatermarkPath());
                        }
                    }

                    return $this->fileNameWebp;
                }
            }
        }

        return Yii::$app->getModule('files')->hostStatic.DIRECTORY_SEPARATOR.$filePath;
//        return $name;
    }

    private function getMinioUrl(): ?string
    {
        if ($this->model->isSvg()) {
            return $this->model->getRootPath();
        }

        $productStorage = $this->model->getProductReadStorage();
        $storage = $productStorage ?? $this->model->getStorage();
        $filename = $productStorage !== null ? $this->model->productImageFilename() : $this->model->filename;
        $keys = $productStorage !== null
            ? $this->model->productPreviewKeys($storage, $this->width, $this->webp)
            : $this->model->getPreviewStorageKeys($this->width, $this->webp);
        $storageKey = $keys[0];

        foreach ($keys as $candidateKey) {
            if ($storage->has($candidateKey)) {
                return $storage->publicUrl($candidateKey)
                    ?? $this->model->getStoragePreviewPath($this->width, $this->webp);
            }
        }
        if ($productStorage !== null) {
            $legacy = Yii::$app->getModule('files')->getStorage();
            $legacyKey = $legacy->previewKey(basename($filename), (string)$this->model->content_type, $this->width, $this->webp);
            if ($legacy->has($legacyKey)) {
                return $legacy->publicUrl($legacyKey)
                    ?? $this->model->getStoragePreviewPath($this->width, $this->webp);
            }
        }

        $cachePath = rtrim(Yii::$app->getModule('files')->cacheFullPath, DIRECTORY_SEPARATOR);
        $this->fileName = $cachePath . DIRECTORY_SEPARATOR . $this->model->makeNameWithSize($this->model->filename, $this->width);
        $this->fileNameWebp = $cachePath . DIRECTORY_SEPARATOR . $this->model->makeNameWithSize($this->model->filename, $this->width, true);
        $this->prepareFolder();

        $sourceImagePath = $this->model->rootPath;
        if ($this->model->isVideo()) {
            $sourceImagePath = $this->fileName . '.jpeg';
            if (!is_file($sourceImagePath)) {
                Yii::createObject(VideoFrameExtractor::class, [
                    $this->model->rootPath,
                    $sourceImagePath,
                ])->extract();
            }
        }

        if (!is_file($sourceImagePath)) {
            return null;
        }

        if ($this->model->usesCanonicalImportPreviews() && $storage instanceof \modules\files\storage\MinioStorage) {
            $temporaryPath = tempnam(sys_get_temp_dir(), 'canonical-preview-');
            if ($temporaryPath === false) {
                throw new ErrorException('Unable to create canonical preview workspace.');
            }
            try {
                $image = \Spatie\Image\Image::load($sourceImagePath);
                $storage->generateImportPreview(
                    $image, $temporaryPath, $this->width, $this->webp,
                    $this->model->content_type,
                    $this->model->shouldApplyPreviewWatermark($this->width, $image->getWidth()),
                    $filename, $this->model->getWatermarkPath()
                );
                return $storage->publicUrl($storageKey)
                    ?? $this->model->getStoragePreviewPath($this->width, $this->webp);
            } finally {
                if (is_file($temporaryPath)) {
                    unlink($temporaryPath);
                }
            }
        }

        if ($this->webp) {
            $ext = strtolower(pathinfo($sourceImagePath, PATHINFO_EXTENSION));
            $isTransparentSource = in_array($ext, ['webp', 'png'], true)
                || in_array($this->model->content_type ?? '', ['image/webp', 'image/png'], true);
            if ($isTransparentSource && !$this->model->isVideo()) {
                $this->createPreviewWebpFromSource($sourceImagePath, $this->model->getWatermarkPath());
            } else {
                $this->createPreviewWebp($sourceImagePath, $this->model->getWatermarkPath());
            }
            $outputPath = $this->fileNameWebp;
            $contentType = 'image/webp';
        } else {
            $this->createPreview($sourceImagePath, $this->model->getWatermarkPath());
            $outputPath = $this->fileName;
            $contentType = 'image/jpeg';
        }

        if (!is_file($outputPath) || filesize($outputPath) === 0) {
            return null;
        }

        $storage->putFile($storageKey, $outputPath, $contentType);
        return $storage->publicUrl($storageKey) ?? $outputPath;
    }

    /**
     * Generate all folders for storing image thumbnails cache.
     */
    protected function prepareFolder()
    {
        $directory = dirname($this->fileName);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new ErrorException('Unable to create preview cache directory.');
        }
    }

    /**
     * Creat JPG preview
     * @param $sourceImagePath
     * @throws ErrorException
     */
    protected function createPreview($sourceImagePath, $watermarkInPng = null)
    {
        $img = new SimpleImage();
        $img->load($sourceImagePath);

        if ($watermarkInPng)
            $img->watermark($watermarkInPng);

        $imgWidth = $img->getWidth();
        $imgHeight = $img->getHeight();

        if ($this->width && $this->width < $imgWidth) {
            $img->resizeToWidth($this->width);
        }

        $saveType = $this->normalizeSaveType((int)$img->image_type);

        $img->save($this->fileName, $saveType, 95);
    }


    /**
     *  Create webp from default preview (jpeg)
     */
    protected function createPreviewWebp($source, $watermarkInPng = null)
    {
        $img = new SimpleImage();
        $img->load($source);

        if ($watermarkInPng) {
            $img->watermark($watermarkInPng);
        }

        $imgWidth = $img->getWidth();
        if ($this->width && $this->width < $imgWidth) {
            $img->resizeToWidth($this->width);
        }

        $img->save($this->fileNameWebp, IMAGETYPE_WEBP, 95);
    }

    /**
     * Create webp from source with transparency preserved (for webp/png).
     * Prefer Imagick, then cwebp (preserves alpha); GD last (often loses alpha on WebP load).
     */
    protected function createPreviewWebpFromSource(string $sourceImagePath, $watermarkInPng = null)
    {
        if (extension_loaded('imagick')) {
            $this->createPreviewWebpFromSourceImagick($sourceImagePath, $watermarkInPng);
            return;
        }

        if (!$watermarkInPng && $this->createPreviewWebpViaCwebp($sourceImagePath)) {
            return;
        }

        $img = new SimpleImage();
        $img->load($sourceImagePath);

        if ($watermarkInPng) {
            $img->watermark($watermarkInPng);
        }

        $imgWidth = $img->getWidth();
        if ($this->width && $this->width < $imgWidth) {
            $img->resizeToWidth($this->width);
        }

        $img->save($this->fileNameWebp, IMAGETYPE_WEBP, 95);
    }

    /**
     * Create webp via cwebp CLI (preserves transparency). Used when Imagick unavailable.
     * Used only when watermark is not requested. Returns true on success.
     */
    protected function createPreviewWebpViaCwebp(string $sourceImagePath): bool
    {
        $cwebp = trim((string) shell_exec('which cwebp 2>/dev/null'));
        if ($cwebp === '') {
            $cwebp = '/usr/bin/cwebp';
        }
        if (!is_file($cwebp)) {
            return false;
        }

        $srcReal = (is_file($sourceImagePath) ? realpath($sourceImagePath) : null) ?: $sourceImagePath;

        $outDir = dirname($this->fileNameWebp);
        if (!is_dir($outDir)) {
            mkdir($outDir, 0755, true);
        }

        $resize = '';
        if ($this->width > 0) {
            $resize = ' -resize ' . (int) $this->width . ' 0';
        }
        $src = escapeshellarg($srcReal);
        $out = escapeshellarg($this->fileNameWebp);
        $cmd = $cwebp . ' -q 95' . $resize . ' ' . $src . ' -o ' . $out . ' 2>&1';
        exec($cmd, $output, $code);

        return $code === 0 && is_file($this->fileNameWebp) && filesize($this->fileNameWebp) > 0;
    }

    /**
     * Create webp from source using Imagick (preserves transparency where GD fails).
     */
    protected function createPreviewWebpFromSourceImagick(string $sourceImagePath, $watermarkInPng = null): void
    {
        $img = new \Imagick($sourceImagePath);
        $img->setImageFormat('webp');
        $w = (int) $img->getImageWidth();
        $h = (int) $img->getImageHeight();

        if ($this->width && $this->width < $w) {
            $img->resizeImage($this->width, (int) round($h * $this->width / $w), \Imagick::FILTER_LANCZOS, 1);
        }

        if ($watermarkInPng && is_file($watermarkInPng)) {
            $stamp = new \Imagick($watermarkInPng);
            $stamp->resizeImage($img->getImageWidth(), $img->getImageHeight(), \Imagick::FILTER_LANCZOS, 1);
            $img->compositeImage($stamp, \Imagick::COMPOSITE_OVER, 0, 0);
            $stamp->destroy();
        }

        $img->setImageCompressionQuality(95);
        $img->writeImage($this->fileNameWebp);
        $img->destroy();
    }

    protected function normalizeSaveType(int $saveType): int
    {
        return match ($saveType) {
            IMAGETYPE_PNG => IMAGETYPE_PNG,
            IMAGETYPE_GIF => IMAGETYPE_GIF,
            default => IMAGETYPE_JPEG,
        };
    }
}
