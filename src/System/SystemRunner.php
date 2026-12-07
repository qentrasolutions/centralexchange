<?php

declare(strict_types=1);

namespace Tx9\System;

interface SystemRunner
{
    public function run(SystemCommand $command): SystemResult;
}
