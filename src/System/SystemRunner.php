<?php

declare(strict_types=1);

namespace Cenx\System;

interface SystemRunner
{
    public function run(SystemCommand $command): SystemResult;
}
