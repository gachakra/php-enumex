## Collection type inference checks

These development-only PHPStan fixtures are not runtime examples or part of the package. With PHPStan 2.3.7 installed separately and the Composer autoloader available, run:

```sh
phpstan analyse --level=max --autoload-file=vendor/autoload.php docs/static-analysis/collection-positive.php
phpstan analyse --level=max --autoload-file=vendor/autoload.php docs/static-analysis/collection-negative.php
```

The positive fixture should produce no errors and infer the declared case and wrapper types, including first-class callables passed to wrapCasesAs(). The two-stage API fixes the native enum type through of() before inferring the wrapper type. The negative fixture must reject the unrelated enum factory and missing constructor factory. Do not add a blanket ignore or assume these fixtures pass before actually running PHPStan. Also analyse `src` separately and distinguish pre-existing Class-based diagnostics.

## Selection type inference

The selection fixture checks concrete native case types, an empty native enum, and Class-based Enum targets containing an unrelated Enum instance alongside a matching scalar. Analyse the trait together with its consumers so PHPStan expands the trait:

```sh
phpstan analyse --level=max --error-format=json --autoload-file=vendor/autoload.php \
  src/EnumTraits/EnumCollections.php src/Internal/NativeCasePredicate.php \
  docs/static-analysis/selection-positive.php > /tmp/selection-positive.json
php docs/static-analysis/check-selection-report.php /tmp/selection-positive.json
```

The report check rejects unexpected diagnostics and explicitly reports the known, pre-existing name-lookup and empty-enum enumeration, random-selection and iteration diagnostics by method and identifier. It does not suppress any diagnostics in the new array-only selection methods, the internal predicate helper or the fixture. The existing collection-positive fixture continues to require zero diagnostics.

## Dynamic first-class callable inference

PHPStan 2.3.7 (also reproduced on `2.3.x-dev@d8b6eb0`) loses the callable signature when a static method is converted to a first-class callable through a variable of type `class-string<T>`, even though a normal static method call can be inferred. This is an analyser limitation, not an EnumEx runtime or generic API limitation. Psalm 7.24.1 preserves the signature without an annotation.

The [class-string Airmail example](../../examples/NativeExtension/Strategies/AirmailPostageByType.php) retains first-class callable syntax and supplies a local PHPStan-specific annotation:

```php
/** @phpstan-var \Closure(AirmailWeight): AirmailRateStrategy $rateFactory */
$rateFactory = $rateType::from(...);
```

Independent review of commit [5222d64](https://github.com/gachakra/php-enumex/commit/5222d64eb51848194740c8f17480db36fcef52ed) verified that PHPStan at maximum level reports zero diagnostics for this example (previously three), infers the wrapper as `AirmailRateStrategy` and the unwrapped case as `AirmailWeight`, and that runtime results are unchanged on PHP 8.4.28 and 8.5.13. Ordinary `@var` also works, but Psalm reports `UnnecessaryVarAnnotation` for it with `--find-unused-variables`; Psalm reads both annotation tags.

The annotation supplies a signature that PHPStan cannot independently verify for this expression. Keep it local to the example; do not weaken the generic contract or suppress unrelated diagnostics. The main README intentionally retains the unannotated PHP syntax. Recheck inference without the annotation when upgrading PHPStan, and remove the workaround once the signature and downstream wrapper type are inferred correctly.

See also the [PHPStan first-class callable implementation inspected during the investigation](https://github.com/phpstan/phpstan-src/blob/d8b6eb084efdb3d40df6f93e34bd5affed6bcb43/src/Reflection/InitializerExprTypeResolver.php#L832-L866).

## Composite type contracts

The composite check analyses the implementation, executable example and positive consumer fixture together at maximum level:

```sh
phpstan analyse --level=max --autoload-file=vendor/autoload.php \
  src/Extension/Composite/EnumComposite.php src/Extension/Composite/EnumCompositeBuilder.php \
  src/Extension/Composite/InheritedCompositeFactories.php \
  examples/NativeExtension/Composite/EnumComposite.php docs/static-analysis/composite-positive.php
phpstan analyse --level=max --autoload-file=vendor/autoload.php docs/static-analysis/composite-negative.php
```

The positive check requires zero diagnostics, including the standard factory return types, list and iterator contracts, typed subclass properties, opt-in subtype-specific factory results and generic builder inference. The legacy subclass-qualified factories must still infer EnumComposite. The negative fixture must report exactly four argument-type diagnostics on the deliberately invalid calls. The CI step checks their identifiers and line numbers; do not suppress unrelated findings.

The Composite `unwrap()` initialization guard remains necessary for subclasses that omit the parent constructor. PHPStan 2.3.7 no longer reports `throws.unusedType` or `isset.initializedProperty` for this guard after custom serialization hooks were introduced: its initialization analysis treats classes with custom serialization as potentially uninitialized outside construction. The formerly required local ignores were therefore removed after independent re-review. Keep the runtime guard and the explicit exception contract; do not suppress unmatched ignores or narrow the CI analysis scope to hide diagnostics.

## Mapping and qualified formatting contracts

The collection positive fixture also checks the distinct native case and configured wrapper types in nameToCase(), valueToCase(), nameToElement() and valueToElement(), plus the scalar maps and qualified information lists. The selection consumer fixture checks the matching native trait APIs. These checks are part of the existing CI commands.

Independent review of PR #18 at commit [103b668](https://github.com/gachakra/php-enumex/commit/103b6682145ad51d3b145dbef9f41af4c0928c69) reproduced a PHPStan 2.3.7 false positive for EnumCollections::valueToName() on both PHP 8.4 and 8.5. For the empty consumer, the checked value map is inferred as `array<int|string, never>`. The callback parameter is specialized to never, and its name property access produces a return-type diagnostic. At runtime array_map() never calls the callback and returns an empty array. The report checker therefore allows only the exact trait path and EmptyColour consumer, the reflected valueToName() method range, identifier `return.type` and message `Anonymous function should return string but returns mixed.`. It reports this separately as a known false positive; the empty fixture and the direct map projection remain unchanged. Other diagnostics must still fail the check. Recheck and remove this allowance when upgrading PHPStan if the diagnostic is resolved.

The new Class-based qualifiedInfo() forwarding alias omits the unresolved JetBrains Pure attribute. The historical debugOutput() method and its existing annotation are unchanged. No new tool dependency or broad source-analysis suppression is introduced.
