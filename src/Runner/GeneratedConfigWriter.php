<?php

declare(strict_types=1);

namespace FluidStan\Runner;

use FluidStan\Configuration\Configuration;
use Nette\Neon\Neon;
use TYPO3Fluid\Fluid\Core\ViewHelper\StrictArgumentProcessor;

/**
 * Writes the PHPStan configuration used to analyse the generated code.
 */
final class GeneratedConfigWriter
{
    /**
     * @param list<string> $extraBootstrapFiles
     */
    public function write(Configuration $configuration, string $generatedDir, string $configFile, ?string $autoloadFile, array $extraBootstrapFiles = []): void
    {
        $bootstrapFiles = array_values(array_unique(array_merge($configuration->bootstrapFiles, $extraBootstrapFiles)));
        if ($autoloadFile !== null && !\in_array($autoloadFile, $bootstrapFiles, true)) {
            array_unshift($bootstrapFiles, $autoloadFile);
        }

        // The project's PHPStan parameters may set single keys of "fluidstan" without losing the others
        $fluidstan = ['strict' => $configuration->strict === true, 'enumConversion' => self::fluidConvertsEnums()];
        $overrides = $configuration->phpstanParameters['fluidstan'] ?? null;
        if (\is_array($overrides)) {
            $fluidstan = array_merge($fluidstan, $overrides);
        }

        $parameters = array_merge([
            // FluidStan's rules implement Fluid's semantics and run at any level; the generated code
            // deliberately contains none of the PHP constructs the levels add checks for
            'level' => 8,
            'paths' => [$generatedDir],
            'tmpDir' => $configuration->tmpDir . '/phpstan',
            'bootstrapFiles' => $bootstrapFiles,
            'reportUnmatchedIgnoredErrors' => false,
            'treatPhpDocTypesAsCertain' => true,
            // Fluid's "array" argument type has no element type; that is not a template bug
            'ignoreErrors' => [
                ['identifier' => 'missingType.iterableValue'],
                ['identifier' => 'missingType.generics'],
                // A condition on an object is not redundant to Fluid: an empty Countable is false
                ['identifier' => 'staticMethod.alreadyNarrowedType', 'message' => '#F::bool\\(\\)#'],
                ['identifier' => 'staticMethod.impossibleType', 'message' => '#F::bool\\(\\)#'],
            ],
        ], $configuration->phpstanParameters);
        $parameters['paths'] = [$generatedDir];
        $parameters['fluidstan'] = $fluidstan;

        $config = [
            'includes' => array_merge([self::extensionFile()], $configuration->phpstanIncludes),
            'parameters' => $parameters,
        ];
        if (!is_dir(\dirname($configFile)) && !mkdir(\dirname($configFile), 0o777, true) && !is_dir(\dirname($configFile))) {
            throw new \RuntimeException(\sprintf('Cannot create directory "%s".', \dirname($configFile)));
        }

        file_put_contents($configFile, Neon::encode($config, true));
    }

    /**
     * Whether the installed Fluid converts a scalar argument value to a case of the declared enum.
     * No released Fluid does so far; the conversion is proposed in TYPO3/Fluid#1396 and recognised
     * by the method it adds, so the analysis follows the Fluid it runs with.
     *
     * Once the minimum Fluid version is the release that has the conversion, this detection and the
     * "enumConversion" parameter can go and ArgumentRule can convert always.
     */
    public static function fluidConvertsEnums(): bool
    {
        return (new \ReflectionClass(StrictArgumentProcessor::class))->hasMethod('convertValueToEnum');
    }

    public static function extensionFile(): string
    {
        return \dirname(__DIR__, 2) . '/extension.neon';
    }
}
