<?php

namespace Modules\LoanManagement\Support;

/**
 * Makes a small display copy of an uploaded image (logo, payment QR, Telegram QR).
 *
 * Staff often upload full phone screenshots (800x1200 PNG, ~800 KB) that print at
 * 36mm. Pages embed these images inline, so a big file makes every print slow.
 * The original is never changed; the small copy is cached and rebuilt when the
 * original changes. Without GD, or on any failure, the original path is returned.
 */
class LoanImageOptimizer
{
    public const MAX_SIDE = 700;

    /** Files at or below this size are used as they are. */
    public const SMALL_BYTES = 150 * 1024;

    public static function displayPath(?string $path, int $maxSide = self::MAX_SIDE): ?string
    {
        if (empty($path) || ! is_file($path)) {
            return $path;
        }

        try {
            return self::optimize($path, $maxSide) ?? $path;
        } catch (\Throwable $e) {
            return $path;
        }
    }

    protected static function optimize(string $path, int $maxSide): ?string
    {
        $size = (int) filesize($path);
        $info = @getimagesize($path);
        if (! $info || ! extension_loaded('gd')) {
            return null;
        }

        [$width, $height, $type] = $info;
        if ($size <= self::SMALL_BYTES && max($width, $height) <= $maxSide) {
            return null;
        }

        $isPng = $type === IMAGETYPE_PNG;
        $cacheDir = storage_path('app/loan-image-cache');
        $cachePath = $cacheDir.DIRECTORY_SEPARATOR
            .sha1($path.'|'.filemtime($path).'|'.$size.'|'.$maxSide)
            .($isPng ? '.png' : '.jpg');

        if (is_file($cachePath)) {
            return $cachePath;
        }

        $source = match ($type) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            default => false,
        };
        if (! $source) {
            return null;
        }

        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($newWidth, $newHeight);
        // White background: QR codes and logos print on white paper.
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($source);

        if (! is_dir($cacheDir) && ! @mkdir($cacheDir, 0755, true) && ! is_dir($cacheDir)) {
            imagedestroy($target);

            return null;
        }

        $tmpPath = $cachePath.'.'.uniqid('', true).'.tmp';
        if ($isPng) {
            // QR codes have few colours: a 256-colour palette keeps them sharp and tiny.
            imagetruecolortopalette($target, true, 256);
            $written = imagepng($target, $tmpPath, 9);
        } else {
            $written = imagejpeg($target, $tmpPath, 85);
        }
        imagedestroy($target);

        if (! $written || ! is_file($tmpPath)) {
            @unlink($tmpPath);

            return null;
        }

        // Keep the original if the copy did not actually get smaller.
        if (filesize($tmpPath) >= $size) {
            @unlink($tmpPath);

            return null;
        }

        @rename($tmpPath, $cachePath);

        return is_file($cachePath) ? $cachePath : null;
    }
}
