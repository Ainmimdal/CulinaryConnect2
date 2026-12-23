<?php

namespace App\Security;

/** Remembers a hash of every source file, so a changed, added or removed file can be found later. */
class IntegrityMonitor
{
    private const PATHS = ['app', 'bootstrap/app.php', 'config', 'routes', 'resources/views', 'public'];

    public static function saveBaseline(): int
    {
        $files = self::scan();
        $body = json_encode($files);
        file_put_contents(self::file(), json_encode(['files' => $files, 'signature' => self::sign($body)]));
        return count($files);
    }

    /** @return array{changed: string[], added: string[], removed: string[]}|null null = no valid baseline */
    public static function compare(): ?array
    {
        $saved = is_file(self::file()) ? json_decode(file_get_contents(self::file()), true) : null;
        if (!$saved || !hash_equals(self::sign(json_encode($saved['files'])), $saved['signature'] ?? '')) {
            return null;
        }
        $now = self::scan();
        $old = $saved['files'];
        return [
            'changed' => array_keys(array_filter($now, fn ($hash, $f) => isset($old[$f]) && $old[$f] !== $hash, ARRAY_FILTER_USE_BOTH)),
            'added' => array_keys(array_diff_key($now, $old)),
            'removed' => array_keys(array_diff_key($old, $now)),
        ];
    }

    private static function scan(): array
    {
        $files = [];
        foreach (self::PATHS as $path) {
            $full = base_path($path);
            $list = is_file($full) ? [new \SplFileInfo($full)]
                : new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS));
            foreach ($list as $file) {
                if ($file->isFile()) {
                    $name = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
                    $files[$name] = hash_file('sha256', $file->getPathname());
                }
            }
        }
        ksort($files);
        return $files;
    }

    private static function sign(string $body): string
    {
        return hash_hmac('sha256', $body, config('app.key'));
    }

    private static function file(): string
    {
        return storage_path('app/integrity.json');
    }
}
