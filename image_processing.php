<?php
/**
 * Optional WebP sidecar generation for new product images.
 * Conversion failures never interrupt the original upload.
 */
function createProductWebpVariant(string $sourcePath, string $mime): bool {
    try {
        if (!function_exists('imagewebp') || !is_file($sourcePath)) return false;
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) return false;
        if ($mime === 'image/jpeg' && !function_exists('imagecreatefromjpeg')) return false;
        if ($mime === 'image/png' && !function_exists('imagecreatefrompng')) return false;

        $info = @getimagesize($sourcePath);
        if (!$info || empty($info[0]) || empty($info[1])) return false;
        $width = (int)$info[0];
        $height = (int)$info[1];
        $pixels = $width * $height;
        if ($pixels < 1 || $pixels > 16000000) return false;

        $limit = trim((string)ini_get('memory_limit'));
        $limitBytes = -1;
        if ($limit !== '' && $limit !== '-1') {
            $unit = strtolower(substr($limit, -1));
            $number = (float)$limit;
            $limitBytes = (int)($number * ($unit === 'g' ? 1073741824 : ($unit === 'm' ? 1048576 : ($unit === 'k' ? 1024 : 1))));
        }
        $needed = $pixels * 6 + 16 * 1024 * 1024;
        if ($limitBytes > 0 && memory_get_usage(true) + $needed > $limitBytes) return false;

        if ($mime === 'image/jpeg') {
            // Skip JPEG conversion if EXIF cannot be checked; preserve original orientation.
            if (!function_exists('exif_read_data')) return false;
            $exif = @exif_read_data($sourcePath, 'IFD0', true);
            $orientation = (int)($exif['IFD0']['Orientation'] ?? 1);
            if ($orientation !== 1) return false;
            $image = @imagecreatefromjpeg($sourcePath);
        } else {
            $image = @imagecreatefrompng($sourcePath);
        }
        if (!$image) return false;

        if ($mime === 'image/png') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        $targetPath = $sourcePath . '.webp';
        $tempPath = $targetPath . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $saved = @imagewebp($image, $tempPath, 82);
        imagedestroy($image);

        if (!$saved || !is_file($tempPath)) {
            if (is_file($tempPath)) @unlink($tempPath);
            return false;
        }
        $originalSize = (int)@filesize($sourcePath);
        $webpSize = (int)@filesize($tempPath);
        if ($webpSize < 1 || ($originalSize > 0 && $webpSize >= (int)($originalSize * 0.95))) {
            @unlink($tempPath);
            return false;
        }
        if (!@rename($tempPath, $targetPath)) {
            @unlink($tempPath);
            return false;
        }
        return true;
    } catch (Throwable $e) {
        error_log('Optional WebP conversion skipped: ' . $e->getMessage());
        return false;
    }
}

function preferredProductImage(string $filename): string {
    $base = basename($filename);
    if ($base === '' || $base === '.' || $base === '..') return $base;
    return is_file(__DIR__ . '/uploads/' . $base . '.webp') ? $base . '.webp' : $base;
}
