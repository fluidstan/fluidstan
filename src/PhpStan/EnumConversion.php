<?php

declare(strict_types=1);

namespace FluidStan\PhpStan;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\EnumCaseReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * The conversion of a scalar argument value to a case of the enum the argument is declared with,
 * as StrictArgumentProcessor::convertValueToEnum() does it: a backed enum is tried by its backing
 * value first, any enum by the name of a case, short or fully qualified. A value that matches
 * nothing stays as it is and fails Fluid's validation.
 */
final readonly class EnumConversion
{
    private const LISTED_CASES = 10;

    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    /**
     * The enum a Fluid argument type names. Fluid asks enum_exists() for the whole type, so a
     * union type that contains an enum is never converted.
     */
    public function enum(string $fluidType): ?ClassReflection
    {
        $class = $this->classReflection($fluidType);
        return $class instanceof ClassReflection && $class->isEnum() ? $class : null;
    }

    /**
     * Whether Fluid finds a case for this constant value.
     */
    public function converts(ClassReflection $enum, int|string $value): bool
    {
        $backingType = $enum->getBackedEnumType();
        if ($backingType instanceof Type) {
            // An int backed enum takes an integer-like string as well
            $backingValue = $backingType->isInteger()->yes() && \is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : $value;
            if (($backingType->isString()->yes() && \is_string($backingValue)) || ($backingType->isInteger()->yes() && \is_int($backingValue))) {
                if (\in_array($backingValue, $this->backingValues($enum), true)) {
                    return true;
                }
            }
        }

        return \is_string($value) && $this->namesCase($enum, $value);
    }

    /**
     * Whether a value that is only known by its type may be converted: any string may be a case
     * name, an integer only a backing value of an int backed enum. An enum without cases takes neither.
     */
    public function mayConvert(ClassReflection $enum, Type $type): bool
    {
        // Nothing converts to a case of an enum that has none
        if ($enum->getEnumCases() === []) {
            return false;
        }

        if ($type->isString()->yes()) {
            return true;
        }

        return $type->isInteger()->yes() && $enum->getBackedEnumType()?->isInteger()->yes() === true;
    }

    /**
     * The values and names Fluid converts to a case, for the error message.
     */
    public function describeCases(ClassReflection $enum): string
    {
        $names = array_values(array_map(static fn(EnumCaseReflection $case): string => $case->getName(), $enum->getEnumCases()));
        $values = array_map(static fn(int|string $value): string => var_export($value, true), $this->backingValues($enum));

        if ($names === []) {
            return 'The enum has no cases.';
        }

        $description = 'Valid case names: ' . $this->enumerate($names) . '.';
        return $values === [] ? $description : 'Valid values: ' . $this->enumerate($values) . '. ' . $description;
    }

    /**
     * @return list<int|string>
     */
    private function backingValues(ClassReflection $enum): array
    {
        if (!$enum->isBackedEnum()) {
            return [];
        }

        $values = [];
        foreach ($enum->getEnumCases() as $case) {
            foreach ($case->getBackingValueType()?->getConstantScalarValues() ?? [] as $value) {
                if (\is_int($value) || \is_string($value)) {
                    $values[] = $value;
                }
            }
        }

        return $values;
    }

    /**
     * Fluid resolves "Enum::NAME" as written and anything else as a constant of the declared enum,
     * and takes whatever constant yields a case of it; defined() sees public constants only.
     */
    private function namesCase(ClassReflection $enum, string $value): bool
    {
        $class = $enum;
        $constant = $value;
        $separator = strpos($value, '::');
        if ($separator !== false) {
            $class = $this->classReflection(substr($value, 0, $separator));
            $constant = substr($value, $separator + 2);
            if (!$class instanceof ClassReflection) {
                return false;
            }
        }

        if ($class->isEnum() && $class->hasEnumCase($constant)) {
            return $class->getName() === $enum->getName();
        }

        if (!$class->hasConstant($constant)) {
            return false;
        }

        $reflection = $class->getConstant($constant);
        return $reflection->isPublic() && (new ObjectType($enum->getName()))->isSuperTypeOf($reflection->getValueType())->yes();
    }

    private function classReflection(string $name): ?ClassReflection
    {
        $name = ltrim($name, '\\');
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $name) !== 1 || !$this->reflectionProvider->hasClass($name)) {
            return null;
        }

        return $this->reflectionProvider->getClass($name);
    }

    /**
     * @param non-empty-list<string> $items
     */
    private function enumerate(array $items): string
    {
        $listed = \array_slice($items, 0, self::LISTED_CASES);
        $more = \count($items) - \count($listed);
        return implode(', ', $listed) . ($more > 0 ? \sprintf(' and %d more', $more) : '');
    }
}
