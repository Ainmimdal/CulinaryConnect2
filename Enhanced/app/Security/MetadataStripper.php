<?php

namespace App\Security;

/**
 * Phone photos carry hidden data such as GPS position and phone model. This removes it from JPG and PNG
 * before the picture is saved, and cuts off anything that was added after the end of the picture.
 */
class MetadataStripper
{
    public static function clean(string $path): void
    {
        $data = file_get_contents($path);
        $clean = match (ImageInspector::type($path)) {
            'jpg' => self::jpeg($data),
            'png' => self::png($data),
            default => null,
        };
        if ($clean !== null) {
            file_put_contents($path, $clean);
        }
    }

    private static function jpeg(string $data): ?string
    {
        $out = "\xFF\xD8";
        $pos = 2;
        while (isset($data[$pos + 3]) && $data[$pos] === "\xFF") {
            $marker = ord($data[$pos + 1]);
            if ($marker === 0xFF) { // padding byte
                $pos++;
                continue;
            }
            if ($marker === 0xDA) { // the picture itself starts here
                $end = strrpos($data, "\xFF\xD9");
                return $end === false ? null : $out . substr($data, $pos, $end + 2 - $pos);
            }
            $length = unpack('n', $data, $pos + 2)[1];
            $segment = substr($data, $pos, $length + 2);
            $isApp = $marker >= 0xE0 && $marker <= 0xEF;
            // Keep JFIF (E0), colour profile (E2) and Adobe colour info (EE). Drop the other APP parts and comments (FE).
            if ((!$isApp && $marker !== 0xFE) || in_array($marker, [0xE0, 0xE2, 0xEE], true)) {
                $out .= $segment;
            } elseif ($marker === 0xE1 && ($turn = self::orientation($segment)) > 1) {
                // Keep only the "which way is up" number, or phone photos would show sideways.
                $out .= "\xFF\xE1\x00\x22Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0" . chr($turn) . "\0\0\0\0\0\0";
            }
            $pos += $length + 2;
        }
        return null;
    }

    private static function orientation(string $segment): int
    {
        $tiff = substr($segment, 10);
        if (substr($segment, 4, 4) !== 'Exif' || strlen($tiff) < 10) {
            return 1;
        }
        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $start = unpack($long, $tiff, 4)[1];
        if ($start + 2 > strlen($tiff)) {
            return 1;
        }
        $count = unpack($short, $tiff, $start)[1];
        for ($i = 0; $i < $count && $start + 14 + $i * 12 <= strlen($tiff); $i++) {
            $entry = $start + 2 + $i * 12;
            if (unpack($short, $tiff, $entry)[1] === 0x0112) {
                $value = unpack($short, $tiff, $entry + 8)[1];
                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }
        return 1;
    }

    private static function png(string $data): ?string
    {
        $out = substr($data, 0, 8);
        $pos = 8;
        while ($pos + 12 <= strlen($data)) {
            $length = unpack('N', $data, $pos)[1];
            $type = substr($data, $pos + 4, 4);
            if (!in_array($type, ['tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME'], true)) {
                $out .= substr($data, $pos, $length + 12);
            }
            if ($type === 'IEND') {
                return $out;
            }
            $pos += $length + 12;
        }
        return null;
    }
}
