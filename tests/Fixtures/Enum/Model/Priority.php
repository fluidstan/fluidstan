<?php

declare(strict_types=1);

namespace FluidStan\Tests\Fixtures\Enum\Model;

enum Priority: int
{
    case LOW = 1;
    case HIGH = 2;
}
