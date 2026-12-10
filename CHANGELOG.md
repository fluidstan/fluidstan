# Changelog

## Unreleased

### Added

- **Scalars for enum arguments.** Where the installed Fluid converts a scalar to a case of the enum an
  argument is declared with (`StrictArgumentProcessor::convertValueToEnum()`, proposed in
  TYPO3/Fluid#1396 and in no release yet), `icon="add"` is no longer reported: a constant passes when
  it is a backing value, an integer-like string for an `int` backed enum, or a case name, short or
  fully qualified. A constant that matches no case stays a `fluidstan.argument.type` error and names
  the valid values and case names. A `string` or `int` that is not constant passes, and is reported as
  `fluidstan.argument.cast` in strict mode. Union types that contain an enum are not converted, as in
  Fluid. With a Fluid that does not convert, nothing changes; `phpstan.parameters.fluidstan.enumConversion`
  overrides the detection.

### Changed

- **Loose equality with PHPStan 2.3.6 and later.** PHPStan narrows after `==` with a literal that null
  cannot equal since 2.3.6, and FluidStan hands comparisons to PHPStan: inside
  `<f:if condition="{label} == 'abc'">` a `string|null` is a `string` now, where it used to stay
  nullable. Nothing changes with earlier PHPStan versions. The README's "Conditions" section and the
  test suite, which expected the earlier outcome with every version, follow.
- `fluidstan` keys under `phpstan.parameters` are merged with FluidStan's own instead of replacing them.

### Fixed

- **Enum passed to an optional enum argument.** With PHPStan 2.3.7 a value typed with the enum, such as
  `Priority` or `Priority|null`, was reported as `fluidstan.argument.type` when it went to an optional
  argument declared with the same enum, and the message named the same type on both sides. PHPStan
  removes a union from an enum in one step since 2.3.7, which left `Priority~Priority` instead of
  nothing. The members of the accepted type are removed one at a time again.

## 0.3.1

FluidStan works with PHPStan 2.3.5 and later again.

### Fixed

- **PHPStan 2.3.5 and later.** `ignoreErrors` and the baseline no longer build PHPStan's internal
  `IgnoredErrorHelper` and `ParentDirectoryRelativePathHelper`, whose constructors are not covered by
  PHPStan's backward compatibility promise; 2.3.5 changed one and every run with `ignoreErrors` failed.
  FluidStan matches the entries itself. Entries keep PHPStan's shape and meaning, with two differences:
  entries for the same error, in the baseline and the main configuration for instance, are no longer
  merged into one, each keeps its own count; and the messages about unmatched entries and counts are
  worded slightly differently.

## 0.3.0

ViewHelpers that assign template variables are detected, an opt-in strict mode reports what Fluid
tolerates silently, and a baseline lets a project adopt FluidStan without fixing everything first.
`fluidstan/typo3` 0.2 keeps working; 0.3 documents the new features for TYPO3 projects.

### Added

- **Variables assigned by ViewHelpers.** A ViewHelper that puts a variable into the template through the
  variable provider is detected: PHPStan runs once over the classes of the ViewHelpers the templates
  use, finds every `add()` and `addAll()` on a variable provider and records the type of the value. A
  name that comes from an argument of the ViewHelper is traced back to it, an assignment that is not
  reached on every path gets `|null`. Where that is not
  enough, the assignment can be declared in `fluidstan.neon` under `viewHelperAssignments` for any
  class, or with a `@fluidstan-assigns` tag in the ViewHelper's docblock; `{target}` names the variable
  after an argument of the call, with the argument's default. After the call the variable is local and
  typed accordingly. A variable a ViewHelper gives its children only exists inside the tag: through a
  `ScopedVariableProvider` the previous value is restored afterwards, with `remove()` after
  `renderChildren()` the variable is gone for good, both as in Fluid; declared with `scope: children`
  or `removed`, or `@fluidstan-assigns-to-children`. Fluid's own ViewHelpers are detected as well,
  except the five the transpiler models itself; the pass is cached per set of ViewHelper files by
  their content and the FluidStan and PHPStan versions.
- **`f:alias` and `f:cycle` variables** exist for their children only, as they do in Fluid; they were
  treated as persistent before.
- **Strict mode.** `strict: true` in `fluidstan.neon` also reports what Fluid tolerates silently: a
  scalar argument value Fluid casts to the declared `string`, `int` or `float` type, losing
  information, a string to `int`, a bool to `string`, `"1.5"` to `int` (`fluidstan.argument.cast`); a
  property path through a value that may be null, `{item.parent.title}` with a nullable parent
  (`fluidstan.property.nullable`); a condition the types decide, such as `<f:if condition="{item}">` on
  an object that cannot be null, reported by PHPStan's own rules as always true or false; a comparison
  of scalars of different kinds, `{count} == '5'`, which Fluid compares loosely
  (`fluidstan.comparison.loose`); and a bool rendered into the output (`fluidstan.output.bool`).
  Without the setting the analysis runs as before and the command points out that `strict: true`
  reports more and `strict: false` ends the note. README "Strict mode" has the details.
- **Baseline and ignored errors.** `--generate-baseline` writes the current errors to
  `fluidstan-baseline.neon`, or to the given path, as `ignoreErrors` entries in PHPStan's format;
  `fluidstan.neon` includes it through `includes`. `ignoreErrors` takes what PHPStan takes, a pattern or
  a map with `message` and/or `identifier`, `path` or `paths`, `count` and `reportUnmatched`, and the
  matching is PHPStan's own: counts are checked and an entry that matches nothing is reported unless
  `reportUnmatchedIgnoredErrors: false` is set. `fluidstan.neon` is read by Nette's configuration
  loader, extended as PHPStan extends it, so `includes` work as in PHPStan. README "Baseline and ignored errors".

### Changed

- **The configuration is validated against a schema**, as PHPStan validates its own: an unknown or
  mistyped parameter in `fluidstan.neon` is an error with Nette's message, such as "Unexpected item
  'nope'". Before, unknown parameters were silently ignored, so a typo in a parameter name stops the
  run now instead of being without effect.

### Fixed

- Union argument types such as `string|int` are checked member by member without casting, as
  Fluid's `StrictArgumentProcessor` validates them; a bool passed to such an argument was accepted.
- `f:alias` assigned nothing: Fluid hands over the `map` argument wrapped in a root node, which the
  check for an array missed, so the aliases were unknown variables inside the tag.
- On Fluid 4 every condition operand counted as a possible string, because PHPStan was asked whether
  it is an `UnsafeHTML`, an interface Fluid 4 does not have, and answered "maybe". Comparisons with an
  object operand never narrowed there.

## 0.2.0

Components get the variables their collection provides, `f:if` conditions narrow types, and the
environment contract for framework adapters grows. Two settings are gone, which is why this is 0.2.

### Added

- **Additional component variables.** Variables a component collection provides through
  `getAdditionalVariables()` are no longer reported as undefined ([#3](https://github.com/fluidstan/fluidstan/issues/3)).
  The method is not executed: PHPStan infers the array shape from its return statements, so
  `{component.class}` is a `string` and `{component.nonexistent}` is an error without any docblock. A
  `@return` array shape on the method takes precedence, a `@var` annotation in the template overrides both.
  Variables that are neither arguments nor provided by the collection are still reported as undefined,
  now with the collection named in the message. A component of a collection counts as a component even
  without `f:argument`.
- **Variable scoping as Fluid does it.** A variable assigned by `f:variable` keeps its local value on the
  paths where it was assigned and the collection's value elsewhere, across conditions and loop
  iterations; loop variables shadow a value for the loop only and are restored afterwards, as Fluid's
  `ForViewHelper` does. An integration test renders 23 templates through real Fluid in every input
  variant and checks that the analysis assumes exactly the values Fluid used.
- **Narrowing through `f:if`.** Inside `<f:if condition="{item}">` the value is not null, false, empty or
  zero, also through `&&` chains, `f:then` and `f:else if`. Conditions are the PHP code Fluid's own
  `BooleanParser` compiles for them, so grammar, precedence and comparison semantics are Fluid's;
  comparisons narrow the way PHPStan narrows PHP comparisons, `===` and size comparisons do, the loose
  `==` does not. The false branch, `||` and values that may be a `Countable` or `UnsafeHTML` are left
  alone on purpose, because Fluid's truthiness and operand conversion differ from PHP's there. The
  README's "Conditions" section lists the rules.
- **Framework-built resolver delegates.** An environment can hand over resolver delegates keyed by the
  namespace string templates refer to, for collections a framework configures without a class, such as
  TYPO3 14.1's `Configuration/Fluid/ComponentCollections.php`. Ignored namespaces (`null`) are passed
  through and Fluid leaves their tags alone.

### Removed

- **The PHPStan rule level.** `phpstan.level` in `fluidstan.neon` and the `-l` option changed nothing:
  FluidStan's checks implement Fluid's semantics and run at any level, and the generated code contains
  none of the constructs the levels add checks for. A configuration that still sets `phpstan.level` is
  rejected with a message.

### Breaking changes

- `FluidStan\Environment\EnvironmentInterface` has a new method, `getResolverDelegates()`, and
  `getNamespaces()` may return `null` for an ignored namespace. Adapters built against 0.1 do not load;
  `fluidstan/typo3` 0.2 requires this release, and this release declares a conflict with
  `fluidstan/typo3` below 0.2.
- `phpstan.level` is rejected, see above.

### Thanks

Simon Praetorius ([@s2b](https://github.com/s2b)) for the issues that shaped this release.

## 0.1.1

Small release with better argument diagnostics and a fix for the package's own Composer scripts.

### Improved

- **All argument errors of a tag are reported.** Fluid's parser stops at the first missing required
  argument or at an undeclared argument and turns the tag into text. FluidStan now lists every
  missing and every undeclared argument, keeps the tag intact so everything nested in it is still
  analysed, and no longer produces the follow-up errors this caused, such as "templating tags not
  properly nested" or values leaking out of the tag's attributes.
- **Clearer message for undeclared component arguments.** Fluid's "Invalid arguments supplied to
  component <shop:atom.price>: string" names the argument after the colon, which reads like a type.
  FluidStan reports it as `Component shop:atom.price has no argument "string".`

### Fixed

- `composer fluidstan` and `composer fluidstan:example` failed inside the package itself, because the
  package is its own Composer root and its binary is not linked into `vendor/bin`.

### Documentation

- Fluid casts scalars before validating ViewHelper arguments, so a string passed to an `int` argument
  is accepted at runtime and not reported. The README explains this with links to the Fluid source;
  an opt-in strict mode is on the roadmap, which now sits at the top of the README.

## 0.1.0

First release. Static analysis for [TYPO3 Fluid](https://github.com/TYPO3/Fluid) templates and
components, powered by [PHPStan](https://phpstan.org). FluidStan parses templates without rendering
them, resolves the PHP types behind their variables and reports what Fluid would otherwise only reveal
at runtime.

### Reports

- Property paths that cannot be resolved, following Fluid's lookup order: array key, `ArrayAccess`,
  PSR container, getter, isser, hasser, public property
- Values that cannot be rendered, such as an object without `__toString()` or an array
- `f:for` over non-iterable values
- ViewHelper and component arguments whose type does not satisfy the argument definition, following
  the rules of Fluid's `StrictArgumentProcessor`
- Non-numeric operands in `{a + b}`
- Undefined variables in components, whose scope is closed
- Unknown ViewHelpers, unknown or missing arguments, unknown component slots, `f:render` of undefined
  sections, deprecated ViewHelper usage and syntax errors

Errors are reported in PHPStan's format, mapped back to template file and line. Each one carries an
identifier (`fluidstan.property.unresolvable`, `fluidstan.argument.type`), so individual rules can be
ignored.

### Typing

Fluid components (Fluid 4.3+, TYPO3 13.4+) declare their argument types with `f:argument` and are
analysed out of the box. Plain templates, partials and layouts have `mixed` variables unless they are
declared through a `@var` annotation in an `f:comment`, where PHPDoc types are allowed.

### Requirements

PHP 8.2 or newer, Fluid 4.4 or 5.x and PHPStan 2. Argument checks always follow Fluid 5's strict
validation, so on Fluid 4, whose runtime is lenient, they report what would fail after an upgrade.
MIT-licensed.

### Known limitations

- Sections are analysed with `mixed` variables.
- Layouts and partials are not analysed with the types of their call sites.
- No baseline file and no result cache yet.
