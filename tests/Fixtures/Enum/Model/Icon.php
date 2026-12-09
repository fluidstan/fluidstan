<?php

declare(strict_types=1);

namespace FluidStan\Tests\Fixtures\Enum\Model;

enum Icon: string
{
    case ADD = 'add';
    case REMOVE = 'remove';

    public const DEFAULT = self::ADD;

    private const HIDDEN = self::REMOVE;

    public function opposite(): self
    {
        return $this === self::HIDDEN ? self::ADD : self::HIDDEN;
    }
}
