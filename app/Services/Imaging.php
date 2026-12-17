<?php

namespace App\Services;

/** Rahbar rasmlarini bir xil formatga keltirish: 4:5 portret, JPEG, ko'pi bilan 1200x1500 (GD). */
class Imaging
{
    public const W = 1200;
    public const H = 1500;

    public static function sniff(string $d): ?string
    {
        if (str_starts_with($d, "\xff\xd8\xff")) return 'jpg';
        if (str_starts_with($d, "\x89PNG\r\n\x1a\n")) return 'png';
        if (substr($d, 0, 4) === 'RIFF' && substr($d, 8, 4) === 'WEBP') return 'webp';
        return null;
    }

    public static function normalize(string $data, int $quality = 92): string
    {
        $im = @imagecreatefromstring($data);
        if (! $im) {
            throw new \RuntimeException('format');
        }
        // telefon rasmlarining burilishi (EXIF)
        if (self::sniff($data) === 'jpg' && function_exists('exif_read_data')) {
            $tmp = tempnam(sys_get_temp_dir(), 'ex');
            file_put_contents($tmp, $data);
            $ex = @exif_read_data($tmp);
            @unlink($tmp);
            $deg = match ($ex['Orientation'] ?? 1) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            if ($deg) {
                $im = imagerotate($im, $deg, 0) ?: $im;
            }
        }
        $w = imagesx($im);
        $h = imagesy($im);
        // shaffof fon -> oq
        $flat = imagecreatetruecolor($w, $h);
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $im, 0, 0, 0, 0, $w, $h);
        $im = $flat;

        $ratio = self::W / self::H;
        if ($w / $h > $ratio) {                 // keng rasm: markazdan kesamiz
            $nw = (int) round($h * $ratio);
            $im = imagecrop($im, ['x' => intdiv($w - $nw, 2), 'y' => 0, 'width' => $nw, 'height' => $h]);
        } else {                                // baland rasm: tepadan (yuz) saqlab pastdan kesamiz
            $nh = (int) round($w / $ratio);
            $y = min((int) round(($h - $nh) * 0.2), $h - $nh);
            $im = imagecrop($im, ['x' => 0, 'y' => $y, 'width' => $w, 'height' => $nh]);
        }
        if (imagesx($im) > self::W) {           // kichik rasm kattalashtirilmaydi
            $im = imagescale($im, self::W, self::H, IMG_BICUBIC);
        }
        imageinterlace($im, true);
        ob_start();
        imagejpeg($im, null, $quality);
        return (string) ob_get_clean();
    }
}
