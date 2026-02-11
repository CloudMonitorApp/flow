<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Support;

class PosixHomeDirectoryResolver implements HomeDirectoryResolver
{
    public function resolve(): ?string
    {
        if (! function_exists('posix_getuid') || ! function_exists('posix_getpwuid')) {
            return null;
        }

        $uid = posix_getuid();
        if (! is_int($uid)) {
            return null;
        }

        $info = posix_getpwuid($uid);
        if (! is_array($info)) {
            return null;
        }

        $dir = $info['dir'] ?? null;

        return is_string($dir) && $dir !== '' ? $dir : null;
    }
}
