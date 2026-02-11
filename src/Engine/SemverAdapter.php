<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Engine;

interface SemverAdapter
{
    public function satisfies(string $version, string $constraint): bool;
}
