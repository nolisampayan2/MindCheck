<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/private_media_storage.php';

const STUDENT_AVATAR_MAX_SOURCE_BYTES = 5 * 1024 * 1024;
const STUDENT_AVATAR_MIN_DIMENSION = 32;
const STUDENT_AVATAR_MAX_DIMENSION = 4096;
const STUDENT_AVATAR_MAX_PIXELS = 12000000;
const STUDENT_AVATAR_REFERENCE_PREFIX = 'private-avatar:';
const STUDENT_AVATAR_STORAGE_NAME_PATTERN = '/\A[a-f0-9]{64}\.(?:jpg|png|webp)\z/D';
const STUDENT_AVATAR_LEGACY_REFERENCE_PATTERN = '/\Aassets\/uploads\/(avatar_[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp))\z/Di';

final class StudentAvatarStorageException extends RuntimeException
{
}

function studentAvatarStorageDirectory(): string
{
    $configuredDirectory = mindcheckConfigValue('MINDCHECK_AVATAR_STORAGE_DIR');
    if (!is_string($configuredDirectory) || trim($configuredDirectory) === '' || str_contains($configuredDirectory, "\0")) {
        throw new StudentAvatarStorageException('Avatar storage is unavailable.');
    }

    $storageDirectory = realpath(trim($configuredDirectory));
    if ($storageDirectory === false || !is_dir($storageDirectory) || !is_writable($storageDirectory)) {
        throw new StudentAvatarStorageException('Avatar storage is unavailable.');
    }

    $storageIsWithinWebRoot = false;
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    if (is_string($documentRoot) && trim($documentRoot) !== '') {
        $resolvedDocumentRoot = realpath($documentRoot);
        if ($resolvedDocumentRoot !== false && studentAvatarPathIsWithin($storageDirectory, $resolvedDocumentRoot)) {
            $storageIsWithinWebRoot = true;
        }
    }

    $projectRoot = realpath(dirname(__DIR__, 2));
    if ($projectRoot !== false && studentAvatarPathIsWithin($storageDirectory, $projectRoot)) {
        $storageIsWithinWebRoot = true;
    }

    if (
        $storageIsWithinWebRoot
        && !mindcheckProtectedMediaStorageIsApproved($storageDirectory, 'avatars')
    ) {
        throw new StudentAvatarStorageException('Avatar storage is unavailable.');
    }

    return $storageDirectory;
}

function studentAvatarPathIsWithin(string $path, string $directory): bool
{
    $path = rtrim(str_replace('\\', '/', $path), '/');
    $directory = rtrim(str_replace('\\', '/', $directory), '/');
    if (DIRECTORY_SEPARATOR === '\\') {
        $path = strtolower($path);
        $directory = strtolower($directory);
    }

    return $path === $directory || str_starts_with($path . '/', $directory . '/');
}

function studentAvatarReference(string $storageName): string
{
    if (preg_match(STUDENT_AVATAR_STORAGE_NAME_PATTERN, $storageName) !== 1) {
        throw new StudentAvatarStorageException('Invalid avatar reference.');
    }

    return STUDENT_AVATAR_REFERENCE_PREFIX . $storageName;
}

function studentAvatarStorageName(string $reference): ?string
{
    if (!str_starts_with($reference, STUDENT_AVATAR_REFERENCE_PREFIX)) {
        return null;
    }

    $storageName = substr($reference, strlen(STUDENT_AVATAR_REFERENCE_PREFIX));
    return preg_match(STUDENT_AVATAR_STORAGE_NAME_PATTERN, $storageName) === 1 ? $storageName : null;
}

function studentAvatarPrivatePath(string $storageName): string
{
    if (preg_match(STUDENT_AVATAR_STORAGE_NAME_PATTERN, $storageName) !== 1) {
        throw new StudentAvatarStorageException('Invalid avatar reference.');
    }

    return studentAvatarStorageDirectory() . DIRECTORY_SEPARATOR . $storageName;
}

/** @return array{reference:string,path:string,mime_type:string} */
function prepareStudentAvatar(string $sourcePath): array
{
    if (!extension_loaded('gd') || !extension_loaded('fileinfo') || !is_uploaded_file($sourcePath)) {
        throw new StudentAvatarStorageException('The profile picture could not be processed.');
    }

    $sourceSize = filesize($sourcePath);
    if ($sourceSize === false || $sourceSize < 1 || $sourceSize > STUDENT_AVATAR_MAX_SOURCE_BYTES) {
        throw new StudentAvatarStorageException('The profile picture could not be processed.');
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo->file($sourcePath);
    $types = [
        'image/jpeg' => ['type' => IMAGETYPE_JPEG, 'extension' => 'jpg'],
        'image/png' => ['type' => IMAGETYPE_PNG, 'extension' => 'png'],
        'image/webp' => ['type' => IMAGETYPE_WEBP, 'extension' => 'webp'],
    ];
    if (!is_string($mimeType) || !isset($types[$mimeType])) {
        throw new StudentAvatarStorageException('The profile picture could not be processed.');
    }

    $imageInfo = studentAvatarGetImageSize($sourcePath);
    if ($imageInfo === false || ($imageInfo[2] ?? null) !== $types[$mimeType]['type']) {
        throw new StudentAvatarStorageException('The profile picture could not be processed.');
    }

    $width = (int) ($imageInfo[0] ?? 0);
    $height = (int) ($imageInfo[1] ?? 0);
    if (
        $width < STUDENT_AVATAR_MIN_DIMENSION
        || $height < STUDENT_AVATAR_MIN_DIMENSION
        || $width > STUDENT_AVATAR_MAX_DIMENSION
        || $height > STUDENT_AVATAR_MAX_DIMENSION
        || ($width * $height) > STUDENT_AVATAR_MAX_PIXELS
    ) {
        throw new StudentAvatarStorageException('The profile picture could not be processed.');
    }

    $image = studentAvatarDecode($sourcePath, $mimeType);
    if (!$image instanceof GdImage) {
        throw new StudentAvatarStorageException('The profile picture could not be processed.');
    }

    try {
        if ($mimeType === 'image/jpeg') {
            $image = studentAvatarApplyJpegOrientation($image, $sourcePath);
        } elseif ($mimeType === 'image/png' || $mimeType === 'image/webp') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        $storageDirectory = studentAvatarStorageDirectory();
        do {
            $storageName = bin2hex(random_bytes(32)) . '.' . $types[$mimeType]['extension'];
            $finalPath = $storageDirectory . DIRECTORY_SEPARATOR . $storageName;
        } while (file_exists($finalPath));

        $temporaryPath = $storageDirectory . DIRECTORY_SEPARATOR . '.mindcheck-avatar-' . bin2hex(random_bytes(32)) . '.tmp';
        $handle = @fopen($temporaryPath, 'x+b');
        if ($handle === false) {
            throw new StudentAvatarStorageException('The profile picture could not be saved.');
        }
        fclose($handle);

        $written = studentAvatarWrite($image, $temporaryPath, $mimeType);
        if (!$written || !is_file($temporaryPath) || !@rename($temporaryPath, $finalPath)) {
            @unlink($temporaryPath);
            throw new StudentAvatarStorageException('The profile picture could not be saved.');
        }

        @chmod($finalPath, 0600);
        return [
            'reference' => studentAvatarReference($storageName),
            'path' => $finalPath,
            'mime_type' => $mimeType,
        ];
    } finally {
        imagedestroy($image);
    }
}

function studentAvatarDecode(string $path, string $mimeType): GdImage|false
{
    set_error_handler(static fn (): bool => true);
    try {
        return match ($mimeType) {
            'image/jpeg' => imagecreatefromjpeg($path),
            'image/png' => imagecreatefrompng($path),
            'image/webp' => imagecreatefromwebp($path),
            default => false,
        };
    } catch (Throwable) {
        return false;
    } finally {
        restore_error_handler();
    }
}

function studentAvatarGetImageSize(string $path): array|false
{
    set_error_handler(static fn (): bool => true);
    try {
        return getimagesize($path);
    } catch (Throwable) {
        return false;
    } finally {
        restore_error_handler();
    }
}

function studentAvatarWrite(GdImage $image, string $path, string $mimeType): bool
{
    set_error_handler(static fn (): bool => true);
    try {
        return match ($mimeType) {
            'image/jpeg' => imagejpeg($image, $path, 88),
            'image/png' => imagepng($image, $path, 6),
            'image/webp' => imagewebp($image, $path, 88),
            default => false,
        };
    } catch (Throwable) {
        return false;
    } finally {
        restore_error_handler();
    }
}

function studentAvatarApplyJpegOrientation(GdImage $image, string $sourcePath): GdImage
{
    if (!function_exists('exif_read_data')) {
        return $image;
    }

    set_error_handler(static fn (): bool => true);
    try {
        $exif = exif_read_data($sourcePath, 'IFD0', true, false);
    } catch (Throwable) {
        $exif = false;
    } finally {
        restore_error_handler();
    }

    $orientation = is_array($exif) ? (int) ($exif['IFD0']['Orientation'] ?? 1) : 1;
    $flip = static function (GdImage $source, int $mode): GdImage {
        if (function_exists('imageflip')) {
            imageflip($source, $mode);
        }
        return $source;
    };

    $orientedImage = match ($orientation) {
        2 => $flip($image, IMG_FLIP_HORIZONTAL),
        3 => imagerotate($image, 180, 0) ?: $image,
        4 => $flip($image, IMG_FLIP_VERTICAL),
        5 => imagerotate($flip($image, IMG_FLIP_HORIZONTAL), 270, 0) ?: $image,
        6 => imagerotate($image, 270, 0) ?: $image,
        7 => imagerotate($flip($image, IMG_FLIP_HORIZONTAL), 90, 0) ?: $image,
        8 => imagerotate($image, 90, 0) ?: $image,
        default => $image,
    };

    if ($orientedImage !== $image) {
        imagedestroy($image);
    }

    return $orientedImage;
}

/** @return array{path:string,mime_type:string}|null */
function resolveStudentAvatar(string $reference): ?array
{
    $storageName = studentAvatarStorageName($reference);
    if ($storageName !== null) {
        $path = studentAvatarPrivatePath($storageName);
    } elseif (preg_match(STUDENT_AVATAR_LEGACY_REFERENCE_PATTERN, $reference, $matches) === 1) {
        $legacyDirectory = realpath(dirname(__DIR__, 2) . '/assets/uploads');
        if ($legacyDirectory === false) {
            return null;
        }
        $path = $legacyDirectory . DIRECTORY_SEPARATOR . $matches[1];
        $resolvedPath = realpath($path);
        if ($resolvedPath === false || !studentAvatarPathIsWithin($resolvedPath, $legacyDirectory)) {
            return null;
        }
        $path = $resolvedPath;
    } else {
        return null;
    }

    if (!is_file($path) || !is_readable($path)) {
        return null;
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo->file($path);
    if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return null;
    }

    return ['path' => $path, 'mime_type' => $mimeType];
}

function deleteStudentAvatar(string $reference): void
{
    $storageName = studentAvatarStorageName($reference);
    if ($storageName !== null) {
        $path = studentAvatarPrivatePath($storageName);
        if (is_file($path)) {
            @unlink($path);
        }
        return;
    }

    if (preg_match(STUDENT_AVATAR_LEGACY_REFERENCE_PATTERN, $reference, $matches) !== 1) {
        return;
    }

    $legacyDirectory = realpath(dirname(__DIR__, 2) . '/assets/uploads');
    if ($legacyDirectory === false) {
        return;
    }
    $path = realpath($legacyDirectory . DIRECTORY_SEPARATOR . $matches[1]);
    if ($path !== false && studentAvatarPathIsWithin($path, $legacyDirectory) && is_file($path)) {
        @unlink($path);
    }
}
