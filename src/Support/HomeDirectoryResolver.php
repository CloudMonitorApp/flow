<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Support;

interface HomeDirectoryResolver
{
    public function resolve(): ?string;
}
