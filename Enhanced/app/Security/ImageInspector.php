<?php

namespace App\Security;

use Illuminate\Http\UploadedFile;

/** Decides from the file CONTENT (not the name or the browser's Content-Type) if an upload is a real picture. */
class ImageInspector
{
    private const SIGNATURES = ['jpg' => "\xFF\xD8\xFF", 'png' => "\x89PNG\r\n\x1a\n", 'gif' => 'GIF8'];
    private const TYPES = ['jpg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'gif' => IMAGETYPE_GIF];

    /** Returns the problem as text, or null if the picture is fine. */
    public static function problem(UploadedFile $file): ?string
    {
        if (!$file->isValid() || $file->getSize() > config('security.upload.max_bytes')) {
            return 'The image must be smaller than 2 MB.';
        }
        $name = strtolower($file->getClientOriginalName());
        if (preg_match('/\.(php\d?|phtml|phar|pht|phps|cgi|pl|asp|aspx|jsp|exe|sh|bat|html?|svg|js)(\.|$)/', $name)) {
            return 'This file name is not allowed.';
        }
        $type = self::type($file->getPathname());
        if (!$type) {
            return 'The file is not a real JPG, PNG or GIF image.';
        }
        $extension = str_replace('jpeg', 'jpg', pathinfo($name, PATHINFO_EXTENSION));
        if ($extension !== $type) {
            return 'The file extension does not match the image content.';
        }
        [$width, $height] = getimagesize($file->getPathname());
        $max = config('security.upload.max_side');
        if ($width > $max || $height > $max) {
            return "The image can be at most $max x $max pixels.";
        }
        if (preg_match('/<\?php|<script|<iframe|__halt_compiler/i', file_get_contents($file->getPathname()))) {
            return 'The image contains hidden code.';
        }
        return null;
    }

    /** jpg, png, gif, or null when the first bytes and the image header do not agree. */
    public static function type(string $path): ?string
    {
        $start = (string) file_get_contents($path, false, null, 0, 8);
        foreach (self::SIGNATURES as $type => $signature) {
            if (str_starts_with($start, $signature)) {
                $info = @getimagesize($path);
                return $info && $info[2] === self::TYPES[$type] ? $type : null;
            }
        }
        return null;
    }
}
