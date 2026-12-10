<?php

declare(strict_types=1);

namespace FluidStan\PhpStan\Rules;

use FluidStan\PhpStan\EnumConversion;
use FluidStan\Transpiler\TypeMapper;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;

/**
 * ViewHelper and component arguments must satisfy the argument definition, as validated at
 * runtime by Fluid's StrictArgumentProcessor. In strict mode a scalar that passes only because
 * Fluid casts it to the declared type is reported as well.
 *
 * Where the installed Fluid converts a scalar to a case of the enum an argument is declared with,
 * a constant that is a backing value or a case name passes, see EnumConversion.
 */
final class ArgumentRule extends FacadeCallRule
{
    private readonly TypeMapper $typeMapper;

    private readonly EnumConversion $enumConversion;

    public function __construct(
        private readonly TypeStringResolver $typeStringResolver,
        ReflectionProvider $reflectionProvider,
        private readonly bool $strict,
        private readonly bool $convertsEnums,
    ) {
        $this->typeMapper = new TypeMapper();
        $this->enumConversion = new EnumConversion($reflectionProvider);
    }

    protected function processFacadeCall(string $method, StaticCall $call, Scope $scope): array
    {
        if ($method !== 'arg') {
            return [];
        }

        $names = $this->argumentType($call, 0, $scope)->getConstantStrings();
        $types = $this->argumentType($call, 2, $scope)->getConstantStrings();
        $viewHelpers = $this->argumentType($call, 4, $scope)->getConstantStrings();
        if (\count($names) !== 1 || \count($types) !== 1 || \count($viewHelpers) !== 1) {
            return [];
        }

        $valueType = $this->argumentType($call, 1, $scope);
        if ($valueType instanceof MixedType) {
            return [];
        }

        $declared = $types[0]->getValue();
        if ($declared === 'mixed') {
            return [];
        }

        $required = $this->argumentType($call, 3, $scope)->isTrue()->yes();
        try {
            $acceptedType = $this->resolve($this->typeMapper->acceptedType($declared), $required);
        } catch (\Throwable) {
            return [RuleErrorBuilder::message(\sprintf('Argument "%s" of %s has an invalid type declaration "%s".', $names[0]->getValue(), $viewHelpers[0]->getValue(), $declared))
                ->identifier('fluidstan.argument.invalidType')
                ->build()];
        }

        $enum = $this->convertsEnums ? $this->enumConversion->enum($declared) : null;
        if ($enum instanceof ClassReflection) {
            return $this->processEnumArgument($enum, $names[0]->getValue(), $viewHelpers[0]->getValue(), $declared, $acceptedType, $valueType);
        }

        if (!$acceptedType->accepts($valueType, true)->yes()) {
            return [RuleErrorBuilder::message(\sprintf(
                'Argument "%s" of %s expects %s, %s given.',
                $names[0]->getValue(),
                $viewHelpers[0]->getValue(),
                $acceptedType->describe(VerbosityLevel::typeOnly()),
                $valueType->describe(VerbosityLevel::typeOnly()),
            ))->identifier('fluidstan.argument.type')->build()];
        }

        if (!$this->strict) {
            return [];
        }

        if ($this->resolve($this->typeMapper->acceptedType($declared, true), $required)->accepts($valueType, true)->yes() && !$this->truncatesNumericString($declared, $valueType)) {
            return [];
        }

        return [RuleErrorBuilder::message(\sprintf(
            'Argument "%s" of %s is declared as %s, %s given: Fluid casts the value.',
            $names[0]->getValue(),
            $viewHelpers[0]->getValue(),
            $declared,
            $valueType->describe(VerbosityLevel::typeOnly()),
        ))->identifier('fluidstan.argument.cast')->build()];
    }

    /**
     * An argument declared with an enum: besides the enum itself Fluid takes a scalar it can convert
     * to a case. A constant is checked against the cases; a string or integer known by its type
     * only may match one, which strict mode reports as a cast.
     *
     * @return list<IdentifierRuleError>
     */
    private function processEnumArgument(ClassReflection $enum, string $name, string $viewHelper, string $declared, Type $acceptedType, Type $valueType): array
    {
        // One member at a time: PHPStan 2.3.7 removes a union from a sealed hierarchy such as an enum
        // in one go, which leaves Priority~Priority instead of never for Priority|null
        $rest = $valueType;
        foreach ($acceptedType instanceof UnionType ? $acceptedType->getTypes() : [$acceptedType] as $accepted) {
            $rest = TypeCombinator::remove($rest, $accepted);
        }

        if ($rest instanceof NeverType) {
            return [];
        }

        $unmatched = [];
        $converted = false;
        foreach ($rest instanceof UnionType ? $rest->getTypes() : [$rest] as $type) {
            $constants = array_filter($type->getConstantScalarValues(), static fn(mixed $value): bool => \is_int($value) || \is_string($value));
            if ($constants !== []) {
                foreach ($constants as $constant) {
                    if (!$this->enumConversion->converts($enum, $constant)) {
                        $unmatched[] = var_export($constant, true);
                    }
                }

                continue;
            }

            if (!$this->enumConversion->mayConvert($enum, $type)) {
                return [RuleErrorBuilder::message(\sprintf(
                    'Argument "%s" of %s expects %s, %s given.',
                    $name,
                    $viewHelper,
                    $acceptedType->describe(VerbosityLevel::typeOnly()),
                    $valueType->describe(VerbosityLevel::typeOnly()),
                ))->identifier('fluidstan.argument.type')->build()];
            }

            $converted = true;
        }

        if ($unmatched !== []) {
            return [RuleErrorBuilder::message(\sprintf(
                'Argument "%s" of %s expects %s, %s given: no case matches. %s',
                $name,
                $viewHelper,
                $acceptedType->describe(VerbosityLevel::typeOnly()),
                implode('|', $unmatched),
                $this->enumConversion->describeCases($enum),
            ))->identifier('fluidstan.argument.type')->build()];
        }

        if (!$this->strict || !$converted) {
            return [];
        }

        return [RuleErrorBuilder::message(\sprintf(
            'Argument "%s" of %s is declared as %s, %s given: Fluid converts the value to a case and rejects it when none matches.',
            $name,
            $viewHelper,
            $declared,
            $valueType->describe(VerbosityLevel::typeOnly()),
        ))->identifier('fluidstan.argument.cast')->build()];
    }

    /**
     * A numeric string survives the cast to int only when its value does: "01" and "1e3" keep it,
     * "1.5" is truncated and "9223372036854775808" capped at PHP_INT_MAX. PHPStan has no type for
     * integer-like strings, so a constant string is checked by its value and an unknown numeric-string
     * is given the benefit of the doubt.
     */
    private function truncatesNumericString(string $declared, Type $valueType): bool
    {
        if (!\in_array(strtolower($declared), ['int', 'integer'], true)) {
            return false;
        }

        foreach ($valueType->getConstantStrings() as $constant) {
            $value = trim($constant->getValue());
            if (is_numeric($value) && !$this->castToIntKeepsValue($value)) {
                return true;
            }
        }

        return false;
    }

    private function castToIntKeepsValue(string $value): bool
    {
        if (preg_match('/^([+-]?)0*(\d+)$/', $value, $match) === 1) {
            // An integer literal: within range when its digits do not exceed those of the limit
            $limit = ltrim((string) ($match[1] === '-' ? PHP_INT_MIN : PHP_INT_MAX), '-');
            return \strlen($match[2]) < \strlen($limit) || (\strlen($match[2]) === \strlen($limit) && $match[2] <= $limit);
        }

        // A decimal or exponent form: integral and small enough for the float to be exact
        $float = (float) $value;
        return $float === floor($float) && abs($float) < 2 ** 53;
    }

    private function resolve(string $type, bool $required): Type
    {
        $resolved = $this->typeStringResolver->resolve($type);
        return $required ? $resolved : TypeCombinator::addNull($resolved);
    }
}
