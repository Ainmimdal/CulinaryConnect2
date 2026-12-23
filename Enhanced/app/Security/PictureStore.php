<?php

namespace App\Security;

use Illuminate\Http\UploadedFile;

/** Keeps uploaded pictures outside public/, under random names that cannot be guessed. */
class PictureStore
{
    public const FOLDERS = ['recipes', 'profiles'];

    public static function save(UploadedFile $file, string $folder): string
    {
        $name = bin2hex(random_bytes(16)) . '.' . ImageInspector::type($file->getPathname());
        MetadataStripper::clean($file->getPathname());
        $file->move(self::folder($folder), $name);
        return $name;
    }

    /** Full path of a stored picture, or null if the name is bad, missing, or points outside the folder. */
    public static function path(string $folder, ?string $name): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}\.(jpe?g|png|gif)$/', (string) $name)) {
            return null;
        }
        $root = realpath(self::folder($folder));
        $path = $root ? realpath($root . DIRECTORY_SEPARATOR . $name) : false;
        return $path && dirname($path) === $root ? $path : null;
    }

    /** Link to PictureController, or null when there is no such picture. */
    public static function url(string $folder, ?string $name): ?string
    {
        return self::path($folder, $name) ? route('picture', ['folder' => $folder, 'name' => $name]) : null;
    }

    public static function delete(string $folder, ?string $name): void
    {
        if ($path = self::path($folder, $name)) {
            unlink($path);
        }
    }

    public static function folder(string $folder): string
    {
        abort_unless(in_array($folder, self::FOLDERS, true), 404);
        return config('security.upload.root') . DIRECTORY_SEPARATOR . $folder;
    }
}
