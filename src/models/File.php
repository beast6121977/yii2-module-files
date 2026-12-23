<?php

namespace modules\files\models;


use ErrorException;
use modules\files\assets\IconHelper;
use modules\files\components\FileBehaviour;
use modules\files\logic\ImagePreviewer;
use Spatie\Image\Exceptions\CouldNotLoadImage;
use Yii;
use Spatie\Image\Image;
use modules\files\storage\StorageException;
use modules\files\storage\StorageInterface;
use yii\base\InvalidConfigException;
use yii\db\ActiveRecord;
use yii\helpers\FileHelper;
use yii\helpers\Url;


/**
 * @property integer $id
 * @property string $class
 * @property string $field
 * @property integer $object_id
 * @property string $title
 * @property string $filename
 * @property string $content_type
 * @property integer $type
 * @property integer $video_status
 * @property integer $ordering
 * @property integer $created
 * @property integer $user_id
 * @property integer $size
 * @property string $hash
 * @property string $alt
 * @property string $href
 * @property string $icon
 * @property string $rootPath
 * @property string|null $watermark
 */
class File extends ActiveRecord
{
    const DIRECTORY_SEPARATOR = "/";
    private const WATERMARK_SIGNATURE_VERSION = 'v2';
    private ?StorageInterface $resolvedProductStorage = null;
    private ?string $resolvedProductStorageKey = null;
    private bool $productStorageSelected = false;
    private bool $deferStorageDeletion = false;


    #[\Override]
    public static function getDb()
    {
        /** @var \modules\files\Module $module */
        $module = Yii::$app->getModule('files');
        return $module->db;
    }

    #[\Override]
    public static function tableName()
    {
        return '{{%file_module}}';
    }

    /**
     * Create hash if its empty
     * @param bool $insert
     * @return bool
     */
    #[\Override]
    public function beforeSave($insert)
    {
        if (!$this->hash) {
            $this->changeHash();
        }
        return parent::beforeSave($insert);
    }

    /**
     * Change object hash
     */
    public function changeHash()
    {
        $this->hash = md5(time() . rand(99999, 99999999));
    }

    public function setHash($imagePath)
    {
        $file = file_get_contents($imagePath);
        $this->hash = hash_file('md5', $file);
        unset($file);
    }

    /**
     * @return string
     */
    public function getIcon()
    {
        $icon = IconHelper::FILE;

        if ($this->content_type == 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            $icon = IconHelper::FILE_WORD;
        }

        if ($this->content_type == 'application/vnd.openxmlformats-officedocument.spreadsheetml.document') {
            $icon = IconHelper::FILE_EXCEL;
        }

        if ($this->content_type == 'application/vnd.openxmlformats-officedocument.presentationml.document') {
            $icon = IconHelper::FILE_POWERPOINT;
        }

        if ($this->content_type == 'application/x-zip-compressed') {
            $icon = IconHelper::FILE_ARCHIVE;
        }

        if ($this->content_type == 'application/octet-stream') {
            $icon = IconHelper::FILE_ARCHIVE;
        }

        if (preg_match('/audio/', $this->content_type)) {
            $icon = IconHelper::FILE_AUDIO;
        }

        if (preg_match('/pdf/', $this->content_type)) {
            $icon = IconHelper::FILE_PDF;
        }

        if ($this->type == FileType::VIDEO) {
            $icon = IconHelper::FILE_VIDEO;
        }

        return $icon;
    }

    function mime_content_type($filename)
    {
        $idx = explode('.', $filename);
        $count_explode = count($idx);
        $idx = strtolower($idx[$count_explode - 1]);

        $mimet = array(
                'txt' => 'text/plain',
                'htm' => 'text/html',
                'html' => 'text/html',
                'php' => 'text/html',
                'css' => 'text/css',
                'js' => 'application/javascript',
                'json' => 'application/json',
                'xml' => 'application/xml',
                'swf' => 'application/x-shockwave-flash',
                'flv' => 'video/x-flv',

            // images
                'png' => 'image/png',
                'jpe' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'jpg' => 'image/jpeg',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'bmp' => 'image/bmp',
                'ico' => 'image/vnd.microsoft.icon',
                'tiff' => 'image/tiff',
                'tif' => 'image/tiff',
                'svg' => 'image/svg+xml',
                'svgz' => 'image/svg+xml',

            // archives
                'zip' => 'application/zip',
                'rar' => 'application/x-rar-compressed',
                'exe' => 'application/x-msdownload',
                'msi' => 'application/x-msdownload',
                'cab' => 'application/vnd.ms-cab-compressed',

            // audio/video
                'mp3' => 'audio/mpeg',
                'qt' => 'video/quicktime',
                'mov' => 'video/quicktime',

            // adobe
                'pdf' => 'application/pdf',
                'psd' => 'image/vnd.adobe.photoshop',
                'ai' => 'application/postscript',
                'eps' => 'application/postscript',
                'ps' => 'application/postscript',

            // ms office
                'doc' => 'application/msword',
                'rtf' => 'application/rtf',
                'xls' => 'application/vnd.ms-excel',
                'ppt' => 'application/vnd.ms-powerpoint',
                'docx' => 'application/msword',
                'xlsx' => 'application/vnd.ms-excel',
                'pptx' => 'application/vnd.ms-powerpoint',


            // open office
                'odt' => 'application/vnd.oasis.opendocument.text',
                'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        );

        if (isset($mimet[$idx])) {
            return $mimet[$idx];
        } else {
            return 'application/octet-stream';
        }
    }


    #[\Override]
    public function rules()
    {
        return [
                [['class', 'field', 'filename', 'content_type', 'type'], 'required'],
                [['object_id', 'type', 'video_status', 'ordering'], 'integer'],
                [['class', 'field', 'title', 'filename', 'content_type', 'alt'], 'string', 'max' => 255],
        ];
    }


    #[\Override]
    public function attributeLabels()
    {
        return [
                'id' => Yii::t('app', 'ID'),
                'class' => Yii::t('app', 'Class'),
                'field' => Yii::t('app', 'Field'),
                'object_id' => Yii::t('app', 'Object ID'),
                'title' => Yii::t('app', 'Title'),
                'filename' => Yii::t('app', 'Filename'),
                'content_type' => Yii::t('app', 'Content Type'),
                'type' => Yii::t('app', 'Type'),
                'video_status' => Yii::t('app', 'Video status'),
                'ordering' => Yii::t('app', 'Ordering'),
                'alt' => Yii::t('app', 'Alternative title'),
        ];
    }

    /**
     * Return root path of preview
     * @return string
     */

    public function getRootPreviewPath()
    {
        if ($this->isSvg()) {
            return $this->getRootPath();
        }

        if ($this->usesMinioStorage()) {
            return $this->getStoragePreviewPath(0, false);
        }

        return Yii::$app->getModule('files')->storageFullPath . $this->filename . '.jpg';
    }

    /**
     * @return bool
     */
    public function isSvg()
    {
        return $this->content_type == 'image/svg+xml';
    }

    /**
     * Return root path of image
     * @return string
     */

    public function getRootPath()
    {
        if ($this->usesMinioStorage()) {
            $productStorage = $this->getProductReadStorage();
            if ($productStorage !== null) {
                return $this->getMaterializedStoragePath(
                    $productStorage->originalKey($this->productImageFilename(), $this->content_type), true, $productStorage, true
                );
            }
            return $this->getMaterializedStoragePath($this->getOriginalStorageKey());
        }

        $module = Yii::$app->getModule('files');
        $legacyPath = rtrim($module->storageFullPath, DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR . ltrim(
                        str_replace('\\', DIRECTORY_SEPARATOR, $this->filename),
                        DIRECTORY_SEPARATOR
                );

        if (is_file($legacyPath)) {
            return $legacyPath;
        }

        return $module->storageFullPath . DIRECTORY_SEPARATOR . $this->getOriginalStorageKey();
    }

    public function getStorage(): StorageInterface
    {
        $module = Yii::$app->getModule('files');
        if (!$this->isProductImage()) {
            $this->resolvedProductStorage = null;
            $this->resolvedProductStorageKey = null;
            $this->productStorageSelected = false;
            return $module->getStorage();
        }
        $identity = (string)$this->filename . ':' . (string)$this->content_type;
        $productStorage = $this->getProductReadStorage();
        $this->productStorageSelected = $productStorage !== null;
        $this->resolvedProductStorage = $productStorage ?? $module->getStorage();
        $this->resolvedProductStorageKey = $identity;
        return $this->resolvedProductStorage;
    }

    private function storageForKey(): StorageInterface
    {
        $identity = (string)$this->filename . ':' . (string)$this->content_type;
        if ($this->isProductImage() && $this->resolvedProductStorage !== null && $this->resolvedProductStorageKey === $identity) {
            return $this->resolvedProductStorage;
        }
        return $this->getStorage();
    }

    private function isProductImage(): bool
    {
        return $this->class === 'modules\\products\\common\\models\\Products' && $this->field === 'image';
    }

    public function productImageFilename(): string
    {
        $filename = ltrim(str_replace('\\', '/', (string)$this->filename), '/');
        if (str_starts_with($filename, 'import_files/')) {
            $filename = substr($filename, strlen('import_files/'));
        }
        return '/' . $filename;
    }

    public function getProductReadStorage(): ?StorageInterface
    {
        if (!$this->isProductImage()) {
            return null;
        }
        $module = Yii::$app->getModule('files');
        if (!$module instanceof \modules\files\Module) {
            throw new \yii\base\InvalidConfigException('Files module is not configured.');
        }
        $storage = $module->getProductStorage();
        return $storage->has($storage->originalKey($this->productImageFilename(), (string)$this->content_type))
            ? $storage : null;
    }

    /** @return list<string> */
    public function productPreviewKeys(StorageInterface $storage, int $width, bool $webp): array
    {
        if ($storage instanceof \modules\files\storage\MinioStorage) {
            return $storage->previewKeysForRecord($this->productImageFilename(), (string)$this->content_type, $width, $webp, (string)$this->hash);
        }
        return [$storage->previewKey($this->productImageFilename(), (string)$this->content_type, $width, $webp)];
    }

    public function getOriginalStorageKey(): string
    {
        $storage = $this->storageForKey();
        $filename = $this->productStorageSelected ? $this->productImageFilename() : $this->filename;
        return $storage->originalKey($filename, $this->content_type);
    }

    public function getPreviewStorageKey(int $width, bool $webp): string
    {
        $storage = $this->storageForKey();
        $filename = $this->productStorageSelected ? $this->productImageFilename() : $this->filename;
        if ($storage instanceof \modules\files\storage\MinioStorage) {
            return $storage->previewKeysForRecord($filename, $this->content_type, $width, $webp, (string)$this->hash)[0];
        }
        return $storage->previewKey($filename, $this->content_type, $width, $webp);
    }

    /** @return list<string> Preferred preview key followed by legacy alternatives. */
    public function getPreviewStorageKeys(int $width, bool $webp): array
    {
        $storage = $this->storageForKey();
        $filename = $this->productStorageSelected ? $this->productImageFilename() : $this->filename;
        if ($storage instanceof \modules\files\storage\MinioStorage) {
            return $storage->previewKeysForRecord(
                $filename, $this->content_type, $width, $webp, (string)$this->hash
            );
        }

        return [$storage->previewKey($filename, $this->content_type, $width, $webp)];
    }

    public function getStoragePreviewPath(int $width, bool $webp): string
    {
        $storage = $this->getProductReadStorage();
        if ($storage !== null) {
            foreach ($this->productPreviewKeys($storage, $width, $webp) as $key) {
                if ($storage->has($key)) {
                    return $this->getMaterializedStoragePath($key, false, $storage, true);
                }
            }
            $legacy = Yii::$app->getModule('files')->getStorage();
            $key = $legacy->previewKey(basename($this->productImageFilename()), (string)$this->content_type, $width, $webp);
            if ($legacy->has($key)) {
                return $this->getMaterializedStoragePath($key, false, $legacy);
            }
        }
        return $this->getStoragePreviewPathForKey($this->getPreviewStorageKey($width, $webp));
    }

    public function getStoragePreviewPathForKey(string $key): string
    {
        return $this->getMaterializedStoragePath($key, false);
    }


    /**
     * Return web path
     * @return string
     */

    public function getHref()
    {
        if ($this->usesMinioStorage()) {
            $productStorage = $this->getProductReadStorage();
            if ($productStorage !== null) {
                $url = $productStorage->publicUrl($productStorage->originalKey($this->productImageFilename(), (string)$this->content_type));
                if ($url !== null) {
                    return $url;
                }
            }
            $publicUrl = $this->getStorage()->publicUrl($this->getOriginalStorageKey());
            if ($publicUrl !== null) {
                return $publicUrl;
            }
        }

        return Url::to(['/files/default/get', 'hash' => $this->hash, 'v' => $this->getDeliveryVersion()]);
    }

    public function getHrefPreview(int $width, bool $webp = false)
    {
        if ($this->usesMinioStorage()) {
            $productStorage = $this->getProductReadStorage();
            if ($productStorage !== null) {
                foreach ($this->productPreviewKeys($productStorage, $width, $webp) as $key) {
                    if ($productStorage->has($key) && ($url = $productStorage->publicUrl($key)) !== null) {
                        return $url;
                    }
                }
                $legacy = Yii::$app->getModule('files')->getStorage();
                $key = $legacy->previewKey(basename($this->productImageFilename()), (string)$this->content_type, $width, $webp);
                if ($legacy->has($key) && ($url = $legacy->publicUrl($key)) !== null) {
                    return $url;
                }
            }
            foreach ($this->getPreviewStorageKeys($width, $webp) as $key) {
                if ($this->getStorage()->has($key)) {
                    $publicUrl = $this->getStorage()->publicUrl($key);
                    if ($publicUrl !== null) {
                        return $publicUrl;
                    }
                }
            }

            if ($webp === true) {
                return $this->getHrefPreview($width, false);
            }

            return '/img/no-photo.svg';
        }

        return Url::to([
                '/files/default/get',
                'hash' => $this->hash,
                'v' => $this->getDeliveryVersion(),
                'width' => $width,
                'webp' => $webp,
        ]);
    }

    /**
     * @return bool
     */
    public function isImage(): bool
    {
        return $this->type == FileType::IMAGE;
    }

    /**
     * Delete files from disk
     */

    /** Delete the relation while a durable cleanup request owns the storage operation. */
    public function deleteRelationForDeferredCleanup(): bool
    {
        $transaction = static::getDb()->getTransaction();
        if (!$this->isProductImage() || $transaction === null || !$transaction->isActive) {
            throw new \RuntimeException('Deferred product image deletion requires an active transaction.');
        }
        $this->deferStorageDeletion = true;
        try {
            return $this->delete() === 1;
        } finally {
            $this->deferStorageDeletion = false;
        }
    }

    #[\Override]
    public function afterDelete()
    {
        if (!$this->deferStorageDeletion) {
            $this->deleteFiles();
        }
        parent::afterDelete();
    }


    /**
     * Delete all files
     */
    public function deleteFiles()
    {
        if ($this->usesMinioStorage()) {
            if ($this->isProductImage()) {
                $basename = basename($this->productImageFilename());
                $otherFiles = static::find()->where(['like', 'filename', $basename]);
                if ($this->id !== null) {
                    $otherFiles->andWhere(['<>', 'id', $this->id]);
                }
                $productImages = (new \yii\db\Query())->from('products')
                    ->where(['like', new \yii\db\Expression('CAST([[images]] AS TEXT)'), $basename]);
                if ($otherFiles->exists() || $productImages->exists(static::getDb())) {
                    return;
                }
            }
            $storage = $this->getStorage();
            $storage->delete($this->getOriginalStorageKey());
            $storage->deleteVariants($this->productStorageSelected ? $this->productImageFilename() : $this->filename);
            return;
        }

        $module = Yii::$app->getModule('files');
        $extension = pathinfo($this->rootPath, PATHINFO_EXTENSION);
        foreach (glob(str_replace(".{$extension}", '*', $this->rootPath)) ?: [] as $path) {
            unlink($path);
        }

        $this->getStorage()->deleteVariants($this->filename);

        $legacyPreviewDirectory = rtrim($module->storageFullPath, DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR . 'previews' . DIRECTORY_SEPARATOR
                . pathinfo($this->filename, PATHINFO_FILENAME);
        if (is_dir($legacyPreviewDirectory)) {
            FileHelper::removeDirectory($legacyPreviewDirectory);
        }
    }

    /**
     * Set object_id to 0 to break link with object
     * @return void
     */
    public function setZeroObject()
    {
        $this->object_id = 0;
        $this->save(false);
    }

    public function shouldApplyWatermark(): bool
    {
        return (bool)($this->getFieldConfig()['apply_watermark'] ?? false);
    }

    public function usesCanonicalImportPreviews(): bool
    {
        return Yii::$app->getModule('files')->storageDriver === 'minio'
            && str_starts_with((string)$this->hash, 'media-v1:');
    }

    /** Canonical rebuilds use the same largest-effective-width policy as import. */
    public function shouldApplyPreviewWatermark(int $width, int $originalWidth): bool
    {
        if (!$this->shouldApplyWatermark()) {
            return false;
        }
        if (!$this->usesCanonicalImportPreviews()) {
            return true;
        }
        $configured = getenv('IMAGE_PREVIEWS_WIDTH');
        $configured = is_string($configured) && $configured !== ''
            ? $configured : '32,64,80,440,600,660,880,1200';
        $eligible = array_filter(
            array_map('intval', explode(',', $configured)),
            static fn(int $candidate): bool => $candidate > 0 && $candidate <= $originalWidth
        );
        return $eligible !== [] && $width === max($eligible);
    }

    public function getWatermarkPath(): ?string
    {
        if (!$this->shouldApplyWatermark()) {
            return null;
        }

        $watermark = $this->getFieldConfig()['watermark'] ?? null;
        if (!$watermark) {
            return null;
        }

        $resolvedPath = Yii::getAlias($watermark, false);
        return $resolvedPath ?: null;
    }

    /**
     * @return string|null
     */
    public function getWatermark(): ?string
    {
        return $this->getWatermarkPath();
    }

    public function getWatermarkSignature(): string
    {
        if (!$this->shouldApplyWatermark()) {
            return 'plain';
        }

        $path = $this->getWatermarkPath();
        if (!$path) {
            return 'wm-missing';
        }

        return substr(md5(implode(':', [
                self::WATERMARK_SIGNATURE_VERSION,
                $path,
                (string)(@filemtime($path) ?: 0),
        ])), 0, 12);
    }

    public function getDeliveryVersion(): string
    {
        return md5(implode(':', [
                $this->hash,
                $this->created,
                $this->size,
                $this->getWatermarkSignature(),
        ]));
    }

    /**
     * @return string
     */
    public function __toString()
    {
        return $this->href;
    }

    /**
     * Return webp path to preview
     * @param int $width = 0
     * @param bool $webp = false
     * @return string|null
     * @throws ErrorException
     */
    public function getPreviewWebPath(int $width = 0, bool $webp = false)
    {
        if ($this->usesMinioStorage()) {
            $productStorage = $this->getProductReadStorage();
            if ($productStorage !== null && $width > 0) {
                foreach ($this->productPreviewKeys($productStorage, $width, $webp) as $key) {
                    if ($productStorage->has($key) && ($url = $productStorage->publicUrl($key)) !== null) {
                        return $url;
                    }
                }
                $legacy = Yii::$app->getModule('files')->getStorage();
                $key = $legacy->previewKey(basename($this->productImageFilename()), (string)$this->content_type, $width, $webp);
                if ($legacy->has($key) && ($url = $legacy->publicUrl($key)) !== null) {
                    return $url;
                }
            }
            $publicUrl = $this->getStorage()->publicUrl($this->getPreviewStorageKey($width, $webp));
            if ($publicUrl !== null) {
                return $publicUrl;
            }
        }

        if (!file_exists($this->getRootPath())) {
            return null;
        }

        if (!$this->isVideo() && !$this->isImage()) {
            throw new ErrorException('Requiested file is not an image and its implsible to resize it.');
        }

        if (!$this->hash) {
            throw new ErrorException('File hash is empty and preview URL cannot be generated.');
        }

        $width = max(0, $width);

        if (Yii::$app->getModule('files')->hostStatic) {
            return
                    Yii::$app->getModule('files')->hostStatic .
                    $this->makeNameWithSize($this->filename, $width, $webp) .
                    "?hash={$this->hash}&width={$width}&webp=" . intval($webp) . "&v={$this->getDeliveryVersion()}";
        }

        return Url::toRoute([
                '/files/default/image',
                'hash' => $this->hash,
                'width' => $width,
                'webp' => (int)$webp,
                'v' => $this->getDeliveryVersion(),
        ]);
    }

    /**
     * @param int $width Ширина изображения
     * @param bool $is_webp
     * @return string|null
     * @throws ErrorException
     */
    public function getUrl(int $width, bool $is_webp): ?string
    {
        $previewer = new ImagePreviewer($this, $width, $is_webp);
        $url = $previewer->getUrl();
        unset($previewer);
        return $url;
    }

    /**
     * @return bool
     */
    public function isVideo(): bool
    {
        return $this->type == FileType::VIDEO
                || str_starts_with((string)$this->content_type, 'video/');
    }

    /**
     * Creates file paths to file versions
     * @param string $name
     * @param int $width = 0
     * @param bool $webp = false
     * @return string
     */
    public function makeNameWithSize($name, int $width = 0, bool $webp = false): string
    {
        $pathInfo = pathinfo($name);
        $directory = $pathInfo['dirname'] ?? '';
        $directory = $directory === '.' ? '' : $directory;
        $directory = ltrim($directory, '/import_files');
        $basename = $pathInfo['filename'] ?? '';
        $watermarkSuffix = $this->shouldApplyWatermark() ? '_wm' . $this->getWatermarkSignature() : '';
        $targetExtension = $this->getPreviewExtension($webp);

        return ($directory ? $directory . DIRECTORY_SEPARATOR : '')
                . $basename
                . $watermarkSuffix
                . '_w'
                . $width
                . '.'
                . $targetExtension;
    }

    /**
     * Returns full path to custom preview version
     * @param int $width = 0
     * @param bool $webp = false
     * @return string
     * @throws ErrorException
     */
    public function getPreviewRootPath(int $width = 0, bool $webp = false): string
    {
        if (!$this->isVideo() && !$this->isImage()) {
            throw new ErrorException('Requiested file is not an image and its implsible to resize it.');
        }
        return $this->makeNameWithSize($this->rootPath, $width, $webp);
    }

    /**
     * @return bool
     */
    public function isFile(): bool
    {
        return $this->type == FileType::FILE;
    }

    protected function getFilesBehavior(): ?FileBehaviour
    {
        foreach ($this->getBehaviorHostCandidates() as $className) {
            $behavior = $this->createFilesBehaviorFromClass($className);
            if (!$behavior) {
                continue;
            }

            if ($className === $this->class) {
                return $behavior;
            }

            if ($behavior->baseClass === $this->class) {
                return $behavior;
            }
        }

        return null;
    }

    protected function getFieldConfig(): array
    {
        $behavior = $this->getFilesBehavior();
        if (!$behavior) {
            return [];
        }

        $config = [
            'watermark' => $behavior->watermark,
            'apply_watermark' => $behavior->apply_watermark,
        ];

        if (array_key_exists($this->field, $behavior->attributes)) {
            $fieldConfig = $behavior->attributes[$this->field];
            if (is_array($fieldConfig)) {
                $config = array_replace($config, $fieldConfig);
            }
        }

        return $config;
    }

    protected function getPreviewExtension(bool $webp = false): string
    {
        if ($webp) {
            return 'webp';
        }

        if ($this->isVideo()) {
            return 'jpeg';
        }

        $extension = strtolower((string)pathinfo($this->rootPath, PATHINFO_EXTENSION));

        return match ($extension) {
            'png' => 'png',
            'gif' => 'gif',
            'jpg', 'jpeg' => 'jpeg',
            default => 'jpeg',
        };
    }

    private function usesMinioStorage(): bool
    {
        return Yii::$app->getModule('files')->storageDriver === 'minio';
    }

    private function getMaterializedStoragePath(string $key, bool $checkExists = true, ?StorageInterface $readStorage = null, bool $productBucket = false): string
    {
        $module = Yii::$app->getModule('files');
        $extension = strtolower(pathinfo($key, PATHINFO_EXTENSION));
        $cacheToken = $key . ':' . (string)$this->hash . ':' . (string)$this->size . ($productBucket ? ':product' : '');
        $filename = sha1($cacheToken) . ($extension !== '' ? '.' . $extension : '');
        $directory = rtrim($module->cacheFullPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'objects';
        $path = $directory . DIRECTORY_SEPARATOR . $filename;

        if (is_file($path)) {
            return $path;
        }

        try {
            $storage = $readStorage ?? $this->getStorage();
            if ($checkExists && !$storage->has($key)) {
                return $path;
            }

            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                return $path;
            }

            $temporaryPath = $storage->getToLocalPath($key);
            try {
                if (!copy($temporaryPath, $path)) {
                    return $path;
                }
            } finally {
                if (is_file($temporaryPath) && !str_starts_with($temporaryPath, $directory . DIRECTORY_SEPARATOR)) {
                    unlink($temporaryPath);
                }
            }
        } catch (StorageException $exception) {
            Yii::warning('Unable to materialize storage object: ' . $exception->getMessage(), __METHOD__);
        }

        return $path;
    }

    protected function getBehaviorHostCandidates(): array
    {
        $candidates = [$this->class];

        if (is_string($this->class) && $this->class !== '') {
            foreach ($this->buildNamespaceVariantCandidates($this->class) as $candidate) {
                $candidates[] = $candidate;
            }

            foreach (get_declared_classes() as $declaredClass) {
                if (is_subclass_of($declaredClass, $this->class)) {
                    $candidates[] = $declaredClass;
                }
            }
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    protected function buildNamespaceVariantCandidates(string $className): array
    {
        $replacements = $this->getNamespaceReplacementOrder();
        $candidates = [];

        foreach ($replacements as $search => $targets) {
            if (!str_contains($className, $search)) {
                continue;
            }

            foreach ($targets as $target) {
                $candidates[] = str_replace($search, $target, $className);
            }
        }

        return $candidates;
    }

    protected function getNamespaceReplacementOrder(): array
    {
        $preferBackend = false;
        $appId = strtolower((string)(Yii::$app->id ?? ''));
        $controllerNamespace = strtolower((string)(Yii::$app->controllerNamespace ?? ''));

        if (
                str_contains($appId, 'back')
                || str_contains($appId, 'admin')
                || str_contains($controllerNamespace, '\\backend\\')
        ) {
            $preferBackend = true;
        }

        $primaryTargets = $preferBackend
                ? ['\\backend\\models\\', '\\frontend\\models\\', '\\api\\models\\']
                : ['\\frontend\\models\\', '\\backend\\models\\', '\\api\\models\\'];

        $secondaryTargets = $preferBackend
                ? ['\\backend\\', '\\frontend\\', '\\api\\']
                : ['\\backend\\', '\\frontend\\', '\\api\\'];

        return [
                '\\common\\models\\' => $primaryTargets,
                '\\common\\' => $secondaryTargets,
        ];
    }

    protected function createFilesBehaviorFromClass(string $className): ?FileBehaviour
    {
        if (!class_exists($className)) {
            return null;
        }

        try {
            $owner = new $className();
            $behavior = $owner->getBehavior('files');
        } catch (\Throwable) {
            return null;
        }

        return $behavior instanceof FileBehaviour ? $behavior : null;
    }

    /**
     * Генерирует превью для загруженного файла
     * @param int|null $maxWidth = null
     * @return void
     * @throws ErrorException
     * @throws InvalidConfigException|CouldNotLoadImage
     */
    public function createPreviews(?int $maxWidth = null): void
    {
        if (!$this->isImage() && !$this->isVideo()) {
            return;
        }

        $module = \Yii::$app->getModule('files');
        /** @var \modules\files\storage\AbstractStorage $storage */
        $productStorage = $this->getProductReadStorage();
        $storage = $productStorage ?? $this->getStorage();
        $filename = $productStorage !== null ? $this->productImageFilename() : $this->filename;
        $originalWidth = 2500;

        $sourcePath = $this->getRootPath();

        $framePath = null;
        if ($this->isVideo()) {
            $framePath = $sourcePath . '.jpeg';
            if (!$this->isValidPreviewImage($framePath)) {
                if (is_file($framePath)) {
                    unlink($framePath);
                }

                \Yii::createObject(\modules\files\logic\VideoFrameExtractor::class, [
                        $sourcePath,
                        $framePath
                ])->extract();
            }

            if (!$this->isValidPreviewImage($framePath)) {
                throw new ErrorException('FFmpeg did not create a valid video preview frame.');
            }

            $sourcePath = $framePath;
        }

        if ($module->storageDriver === 'local' || $this->usesCanonicalImportPreviews()) {
            if (!file_exists($sourcePath)) {
                return;
            }

            $originalSize = getimagesize($sourcePath);
            $originalWidth = $originalSize[0];
        }

        if ($maxWidth === null) {
            $behavior = $this->getFilesBehavior();
            $maxWidth = $behavior->attributes[$this->field]['maxWidth'] ?? null;
        }

        foreach ($module->previewWidths as $width) {
            if ($maxWidth > 0 && $width > $maxWidth) {
                continue;
            }

            if ($width < $originalWidth) {
                $tmpPath = $storage->getTmpPath($filename);
                $previewMethod = $storage instanceof \modules\files\storage\MinioStorage && str_starts_with((string)$this->hash, 'media-v1:')
                    ? 'generateImportPreview' : 'generatePreview';
                $storage->$previewMethod(
                        Image::load($sourcePath),
                        $tmpPath,
                        $width,
                        false,
                        'image/jpeg',
                        $this->shouldApplyPreviewWatermark($width, $originalWidth),
                        $filename,
                        $this->getWatermarkPath()
                );
                $previewMethod = $storage instanceof \modules\files\storage\MinioStorage && str_starts_with((string)$this->hash, 'media-v1:')
                    ? 'generateImportPreview' : 'generatePreview';
                $storage->$previewMethod(
                        Image::load($sourcePath),
                        $tmpPath,
                        $width,
                        true,
                        'image/webp',
                        $this->shouldApplyPreviewWatermark($width, $originalWidth),
                        $this->filename,
                        $this->getWatermarkPath()
                );
                if (is_file($tmpPath)) {
                    unlink($tmpPath);
                }
            }
        }

        if ($framePath && is_file($framePath)) {
            unlink($framePath);
        }
    }

    /**
     * Генерирует одно превью для загруженного файла в формате webp
     * @param array<int> $widths
     * @return void
     * @throws ErrorException
     * @throws InvalidConfigException|CouldNotLoadImage
     */
    public function createPreviewsByWidths(array $widths): void
    {
        if (!$this->isImage() && !$this->isVideo()) {
            return;
        }

        $module = \Yii::$app->getModule('files');
        /** @var \modules\files\storage\AbstractStorage $storage */
        $productStorage = $this->getProductReadStorage();
        $storage = $productStorage ?? $this->getStorage();
        $filename = $productStorage !== null ? $this->productImageFilename() : $this->filename;
        $originalWidth = 2500;

        $sourcePath = $this->getRootPath();

        if ($this->isVideo()) {
            throw new \LogicException('Only images');
        }

        if ($module->storageDriver === 'local' || $this->usesCanonicalImportPreviews()) {
            if (!file_exists($sourcePath)) {
                return;
            }

            $originalSize = getimagesize($sourcePath);
            $originalWidth = $originalSize[0];
        }
        $tmpPath = $storage->getTmpPath($filename);

        foreach ($widths as $width) {
            $widthForGenerate = min($width, $originalWidth);
            $previewMethod = $storage instanceof \modules\files\storage\MinioStorage && str_starts_with((string)$this->hash, 'media-v1:')
                ? 'generateImportPreview' : 'generatePreview';
            $storage->$previewMethod(
                    Image::load($sourcePath),
                    $tmpPath,
                    $widthForGenerate,
                    true,
                    'image/webp',
                    $this->shouldApplyPreviewWatermark($widthForGenerate, $originalWidth),
                    $filename,
                    $this->getWatermarkPath()
            );
        }

        if (is_file($tmpPath)) {
            unlink($tmpPath);
        }
    }

    private function isValidPreviewImage(string $path): bool
    {
        return is_file($path) && @getimagesize($path) !== false;
    }

    public function getPublicSrc($width, $webp)
    {
        if ($this->getProductReadStorage() !== null) {
            return $this->getHrefPreview((int)$width, (bool)$webp);
        }
        $module = \Yii::$app->getModule('files');
        return $module->hostStatic . DIRECTORY_SEPARATOR . $this->getPreviewStorageKey($width, $webp);
    }

    public function getOriginalPublicUrl()
    {
        $productStorage = $this->getProductReadStorage();
        if ($productStorage !== null) {
            $key = $productStorage->originalKey($this->productImageFilename(), '');
            return $productStorage->publicUrl($key);
        }
        $storage = $this->getStorage();
        return $storage->publicUrl($storage->originalKey(basename($this->filename), ''));
    }


}
