<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/private_media_storage.php';

const JOURNAL_DRAWING_MAX_SOURCE_BYTES = 4 * 1024 * 1024;
const JOURNAL_DRAWING_MAX_STORED_BYTES = 2 * 1024 * 1024;
const JOURNAL_DRAWING_MIN_DIMENSION = 64;
const JOURNAL_DRAWING_MAX_DIMENSION = 2048;
const JOURNAL_DRAWING_MAX_PIXELS = 4000000;
const JOURNAL_DRAWING_MIME_TYPE = 'image/png';
const JOURNAL_DRAWING_STORAGE_NAME_PATTERN = '/\A[a-f0-9]{64}\.png\z/D';

final class JournalDrawingStorageException extends RuntimeException
{
    public string $errorCode;

    public function __construct(string $errorCode)
    {
        $this->errorCode = $errorCode;
        parent::__construct('The drawing could not be processed.');
    }
}

function journalDrawingStorageDirectory(): string
{
    $configuredDirectory = mindcheckConfigValue('MINDCHECK_DRAWING_STORAGE_DIR');

    if (!is_string($configuredDirectory) || trim($configuredDirectory) === '') {
        throw new JournalDrawingStorageException('STORAGE_NOT_CONFIGURED');
    }

    $configuredDirectory = trim($configuredDirectory);
    if (str_contains($configuredDirectory, "\0")) {
        throw new JournalDrawingStorageException('STORAGE_INVALID');
    }

    $storageDirectory = realpath($configuredDirectory);
    if ($storageDirectory === false || !is_dir($storageDirectory) || !is_writable($storageDirectory)) {
        throw new JournalDrawingStorageException('STORAGE_INVALID');
    }

    $webRoots = [];
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    if (is_string($documentRoot) && trim($documentRoot) !== '') {
        $resolvedDocumentRoot = realpath($documentRoot);
        if ($resolvedDocumentRoot !== false) {
            $webRoots[] = $resolvedDocumentRoot;
        }
    }

    $projectRoot = realpath(dirname(__DIR__, 2));
    if ($projectRoot !== false) {
        $webRoots[] = $projectRoot;
    }

    $storageIsWithinWebRoot = false;
    foreach (array_unique($webRoots) as $webRoot) {
        if (journalDrawingPathIsWithin($storageDirectory, $webRoot)) {
            $storageIsWithinWebRoot = true;
            break;
        }
    }

    if (
        $storageIsWithinWebRoot
        && !mindcheckProtectedMediaStorageIsApproved($storageDirectory, 'drawings')
    ) {
        throw new JournalDrawingStorageException('STORAGE_IN_WEB_ROOT');
    }

    return $storageDirectory;
}

function journalDrawingPathIsWithin(string $path, string $directory): bool
{
    $normalizedPath = rtrim(str_replace('\\', '/', $path), '/');
    $normalizedDirectory = rtrim(str_replace('\\', '/', $directory), '/');

    if (DIRECTORY_SEPARATOR === '\\') {
        $normalizedPath = strtolower($normalizedPath);
        $normalizedDirectory = strtolower($normalizedDirectory);
    }

    return $normalizedPath === $normalizedDirectory
        || str_starts_with($normalizedPath . '/', $normalizedDirectory . '/');
}

function isValidJournalDrawingStorageName(string $storageName): bool
{
    return preg_match(JOURNAL_DRAWING_STORAGE_NAME_PATTERN, $storageName) === 1;
}

function journalDrawingStoragePath(string $storageName): string
{
    if (!isValidJournalDrawingStorageName($storageName)) {
        throw new JournalDrawingStorageException('INVALID_STORAGE_NAME');
    }

    return journalDrawingStorageDirectory() . DIRECTORY_SEPARATOR . $storageName;
}

function storeValidatedJournalDrawing(string $sourcePath): array
{
    $preparedDrawing = prepareValidatedJournalDrawing($sourcePath);

    try {
        finalizePreparedJournalDrawing($preparedDrawing);

        return journalDrawingPublicMetadata($preparedDrawing);
    } catch (Throwable $exception) {
        discardPreparedJournalDrawing($preparedDrawing);

        if ($exception instanceof JournalDrawingStorageException) {
            throw $exception;
        }

        throw new JournalDrawingStorageException('STORAGE_WRITE_FAILED');
    }
}

function prepareValidatedJournalDrawing(string $sourcePath): array
{
    if (!extension_loaded('gd') || !extension_loaded('fileinfo')) {
        throw new JournalDrawingStorageException('IMAGE_RUNTIME_UNAVAILABLE');
    }

    if (!is_file($sourcePath) || !is_readable($sourcePath)) {
        throw new JournalDrawingStorageException('INVALID_SOURCE');
    }

    $sourceSize = filesize($sourcePath);
    if ($sourceSize === false || $sourceSize < 1 || $sourceSize > JOURNAL_DRAWING_MAX_SOURCE_BYTES) {
        throw new JournalDrawingStorageException('INVALID_FILE_SIZE');
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    if ($fileInfo->file($sourcePath) !== JOURNAL_DRAWING_MIME_TYPE) {
        throw new JournalDrawingStorageException('INVALID_IMAGE_TYPE');
    }

    $imageInfo = journalDrawingGetImageSize($sourcePath);
    if ($imageInfo === false || ($imageInfo[2] ?? null) !== IMAGETYPE_PNG) {
        throw new JournalDrawingStorageException('INVALID_PNG');
    }

    $width = (int) ($imageInfo[0] ?? 0);
    $height = (int) ($imageInfo[1] ?? 0);
    journalDrawingValidateDimensions($width, $height);

    $image = journalDrawingDecodePng($sourcePath);
    if ($image === false) {
        throw new JournalDrawingStorageException('INVALID_PNG');
    }

    imagealphablending($image, false);
    imagesavealpha($image, true);

    $storageDirectory = journalDrawingStorageDirectory();
    do {
        $temporaryPath = $storageDirectory . DIRECTORY_SEPARATOR
            . '.mindcheck-drawing-' . bin2hex(random_bytes(32)) . '.tmp';
        $temporaryHandle = @fopen($temporaryPath, 'x+b');
    } while ($temporaryHandle === false && file_exists($temporaryPath));

    if ($temporaryHandle === false) {
        imagedestroy($image);
        throw new JournalDrawingStorageException('STORAGE_WRITE_FAILED');
    }
    fclose($temporaryHandle);

    $preparedSuccessfully = false;
    try {
        if (!journalDrawingWritePng($image, $temporaryPath)) {
            throw new JournalDrawingStorageException('STORAGE_WRITE_FAILED');
        }

        $storedSize = filesize($temporaryPath);
        if ($storedSize === false || $storedSize < 1 || $storedSize > JOURNAL_DRAWING_MAX_STORED_BYTES) {
            throw new JournalDrawingStorageException('SANITIZED_FILE_TOO_LARGE');
        }

        if ($fileInfo->file($temporaryPath) !== JOURNAL_DRAWING_MIME_TYPE) {
            throw new JournalDrawingStorageException('STORAGE_WRITE_FAILED');
        }

        do {
            $storageName = bin2hex(random_bytes(32)) . '.png';
            $finalPath = journalDrawingStoragePath($storageName);
        } while (file_exists($finalPath));

        $preparedSuccessfully = true;
        return [
            'storage_name' => $storageName,
            'mime_type' => JOURNAL_DRAWING_MIME_TYPE,
            'width' => $width,
            'height' => $height,
            'byte_size' => $storedSize,
            'temporary_path' => $temporaryPath,
            'final_path' => $finalPath,
        ];
    } catch (Throwable $exception) {
        if ($exception instanceof JournalDrawingStorageException) {
            throw $exception;
        }

        throw new JournalDrawingStorageException('STORAGE_WRITE_FAILED');
    } finally {
        imagedestroy($image);
        if (!$preparedSuccessfully && is_file($temporaryPath)) {
            @unlink($temporaryPath);
        }
    }
}

function finalizePreparedJournalDrawing(array $preparedDrawing): void
{
    $temporaryPath = journalDrawingPreparedTemporaryPath($preparedDrawing);
    $storageName = $preparedDrawing['storage_name'] ?? null;
    $finalPath = $preparedDrawing['final_path'] ?? null;

    if (!is_string($storageName) || !isValidJournalDrawingStorageName($storageName)) {
        throw new JournalDrawingStorageException('INVALID_STORAGE_NAME');
    }

    $expectedFinalPath = journalDrawingStoragePath($storageName);
    if (!is_string($finalPath) || $finalPath !== $expectedFinalPath || file_exists($finalPath)) {
        throw new JournalDrawingStorageException('STORAGE_WRITE_FAILED');
    }

    if (!rename($temporaryPath, $finalPath)) {
        throw new JournalDrawingStorageException('STORAGE_WRITE_FAILED');
    }

    @chmod($finalPath, 0600);
}

function discardPreparedJournalDrawing(array $preparedDrawing): void
{
    $temporaryPath = $preparedDrawing['temporary_path'] ?? null;
    if (is_string($temporaryPath) && is_file($temporaryPath)) {
        try {
            $validatedTemporaryPath = journalDrawingPreparedTemporaryPath($preparedDrawing);
            @unlink($validatedTemporaryPath);
        } catch (JournalDrawingStorageException) {
            // Never remove a path that fails the service's containment checks.
        }
    }

    $storageName = $preparedDrawing['storage_name'] ?? null;
    if (is_string($storageName) && isValidJournalDrawingStorageName($storageName)) {
        try {
            $finalPath = journalDrawingStoragePath($storageName);
            if (is_file($finalPath)) {
                @unlink($finalPath);
            }
        } catch (JournalDrawingStorageException) {
            // Cleanup remains best-effort when storage configuration is unavailable.
        }
    }
}

function journalDrawingPreparedTemporaryPath(array $preparedDrawing): string
{
    $temporaryPath = $preparedDrawing['temporary_path'] ?? null;
    if (!is_string($temporaryPath) || !is_file($temporaryPath)) {
        throw new JournalDrawingStorageException('INVALID_SOURCE');
    }

    $resolvedTemporaryPath = realpath($temporaryPath);
    $storageDirectory = journalDrawingStorageDirectory();
    if (
        $resolvedTemporaryPath === false
        || !journalDrawingPathIsWithin($resolvedTemporaryPath, $storageDirectory)
        || !str_starts_with(basename($resolvedTemporaryPath), '.mindcheck-drawing-')
    ) {
        throw new JournalDrawingStorageException('STORAGE_INVALID');
    }

    return $resolvedTemporaryPath;
}

function journalDrawingPublicMetadata(array $preparedDrawing): array
{
    return [
        'storage_name' => (string) $preparedDrawing['storage_name'],
        'mime_type' => (string) $preparedDrawing['mime_type'],
        'width' => (int) $preparedDrawing['width'],
        'height' => (int) $preparedDrawing['height'],
        'byte_size' => (int) $preparedDrawing['byte_size'],
    ];
}

function journalDrawingValidateDimensions(int $width, int $height): void
{
    if (
        $width < JOURNAL_DRAWING_MIN_DIMENSION
        || $height < JOURNAL_DRAWING_MIN_DIMENSION
        || $width > JOURNAL_DRAWING_MAX_DIMENSION
        || $height > JOURNAL_DRAWING_MAX_DIMENSION
        || ($width * $height) > JOURNAL_DRAWING_MAX_PIXELS
    ) {
        throw new JournalDrawingStorageException('INVALID_DIMENSIONS');
    }
}

function journalDrawingDecodePng(string $path): GdImage|false
{
    set_error_handler(static fn (): bool => true);
    try {
        try {
            return imagecreatefrompng($path);
        } catch (Throwable) {
            return false;
        }
    } finally {
        restore_error_handler();
    }
}

function journalDrawingGetImageSize(string $path): array|false
{
    set_error_handler(static fn (): bool => true);
    try {
        try {
            return getimagesize($path);
        } catch (Throwable) {
            return false;
        }
    } finally {
        restore_error_handler();
    }
}

function journalDrawingWritePng(GdImage $image, string $path): bool
{
    set_error_handler(static fn (): bool => true);
    try {
        try {
            return imagepng($image, $path, 6);
        } catch (Throwable) {
            return false;
        }
    } finally {
        restore_error_handler();
    }
}

function resolveStoredJournalDrawing(string $storageName): string
{
    $path = journalDrawingStoragePath($storageName);
    if (!is_file($path) || !is_readable($path)) {
        throw new JournalDrawingStorageException('DRAWING_NOT_FOUND');
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $imageInfo = journalDrawingGetImageSize($path);
    if (
        $fileInfo->file($path) !== JOURNAL_DRAWING_MIME_TYPE
        || $imageInfo === false
        || ($imageInfo[2] ?? null) !== IMAGETYPE_PNG
    ) {
        throw new JournalDrawingStorageException('STORED_DRAWING_INVALID');
    }

    return $path;
}

function deleteStoredJournalDrawing(string $storageName): bool
{
    $path = journalDrawingStoragePath($storageName);
    return !file_exists($path) || (is_file($path) && @unlink($path));
}
