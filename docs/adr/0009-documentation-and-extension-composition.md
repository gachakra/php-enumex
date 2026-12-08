# ADR 0009: Explain common enum behavior and composition through useful examples

- Status: Accepted (reviewed documentation and examples for v3; no library API change in this ADR)
- Date: 2026-12-03
- Related: ADR 0001, 0004, 0006, 0007, 0010

## Context

EnumEx v2.0.0 has been released. The README currently lists "5. Backed enum cases" among Useful patterns. Its CurrencyFormatter example illustrates string-backed values and formatting, while the Quick examples already illustrate integer-backed ByteUnit cases. The example is valid, but the common API for pure and backed enums is a feature rather than a distinct design pattern. Formatting also overlaps the presentation concerns of the first pattern.

The next documentation improvement should make the benefit to callers explicit: they do not need to distinguish pure and backed enums when using the common EnumEx API. This is not a promise that every native enum operation or every enum type is interchangeable.

## Proposed documentation direction

Prefer the heading "Working with enums regardless of their type" outside the numbered Useful patterns, for example in a common-features section within Native Enum Extensions. Explain both pure and backed enums explicitly in the prose.

> EnumEx lets you work with both pure and backed enums through the same API, without having to distinguish between them.

For example, assuming the Direction and Currency enums used in the examples:

```php
EnumCase::of(Direction::North)->value(); // 'North'
EnumCase::of(Currency::JPY)->value();    // 'JPY'
```

A pure case's logical value is its name; a backed case's logical value is the original int/string backing value. The default string conversion uses that logical value. EnumCollection and EnumCollections also share the logical-value, lookup and selection contracts. Native from()/tryFrom() and backing properties remain specific to backed enums; the wrapper does not erase the originating type. PHP's UnitEnum includes backed enums, so use "pure and backed enums" rather than implying UnitEnum excludes BackedEnum.

Keep the CurrencyFormatter example available, with its existing grouping option and fixed formatting convention (not locale-aware or currency conversion). Decide whether to retain a shorter example in the common-features section or refer to it from the presentation pattern and runnable examples. Do not duplicate a large formatter definition merely to demonstrate the logical-value contract.

## A distinct useful pattern: composing enum extensions

Add a proposed "Composing enum extensions" pattern that shows how existing extension objects can be composed without a change to EnumEx itself. A localized OrderStatusPresentation can be reused by another extension rather than duplicating its label logic or deriving from its concrete class.

For example, reusing the OrderStatus and OrderStatusPresentation definitions already in the README:

```php
/** @extends EnumCase<OrderStatus> */
final readonly class OrderStatusBadge extends EnumCase {

    public function __construct(
        private OrderStatusPresentation $presentation,
    ) {
        parent::__construct($presentation->unwrap());
    }

    public function label(): string {
        return $this->presentation->label();
    }

    public function color(): string {
        return match ($this->unwrap()) {
            OrderStatus::Pending => 'gray',
            OrderStatus::Paid    => 'green',
        };
    }
}

$presentation = new OrderStatusPresentation(OrderStatus::Paid, 'ja');

$badge = new OrderStatusBadge($presentation);

$badge->label(); // '支払い済み'
$badge->color(); // 'green'

$badge->is($presentation);     // true
$badge->is(OrderStatus::Paid); // true
```

This is composition/delegation, resembling a decorator. It is not a claim to implement the GoF Composite or Decorator pattern as a general library abstraction. The extension can retain another extension and explicitly delegate selected behavior. The original native case remains the identity of each wrapper; contextual state, wrapper class and delegated behavior do not participate in is().

Rewrapping a native case in a different extension is already possible through unwrap(), for example ByteUnitHex::from($decimal->unwrap()). Rewrapping discards the previous wrapper unless the new object explicitly retains it. Layered composition is distinct from such replacement.

Do not broaden EnumCase::of() or the protected parent constructor to accept another EnumCase simply for this example. The current API accepts UnitEnum, stores the native case, and returns it from unwrap(). Automatically flattening a wrapper or retaining it would have different semantics. A future proposal must justify which semantics are useful and preserve the established identity and generic contracts.

## Combining different native enums

An OrderStatusPolicy containing an OrderStatus and UserRole was considered. An extension can hold the role as context, expose canCancel(), and use wrapCasesAs() and filter() to obtain cancellable statuses for a specific role. However, ordinary native methods such as OrderStatus::Paid->canCancel(UserRole::Admin), or a stateless policy service, can express the basic predicate without EnumEx. The wrapper also compares identity only by OrderStatus, not by role.

Do not present this simple predicate as a distinct new benefit merely because it uses two enums. A useful example should demonstrate independent behavior reuse or a genuinely composite value with multi-case identity, selection or other reusable operations. ADR 0010 explores a separate abstraction for the latter; it is not an existing feature.

## Consequences and validation

- Preserve the existing first four useful patterns: presentation/context, extending third-party enums, inheritance, and strategy. Add composition as a useful pattern once its runnable example is validated.
- Keep the common pure/backed feature clearly distinguishable from these patterns. Exact section placement and final ordering remain open.
- Extend or add a runnable sample with assertions for both presentation and badge behavior, original native case identity, and distinct contexts. Reuse shared definitions without duplicate declarations; decide the final sample location and whether to show collection composition only if it adds value.
- Use concise independent README snippets and link to executable implementations. Keep the code readable, with aligned declarations and match arms and no blank line immediately after an enum opening brace. Retain blank lines between meaningful operation groups.
- Preserve historical text in README-ClassBased.md and the Background section of the main README. Preserve existing public APIs and do not modify release tags.
- Verify PHP 8.4/8.5, assertions, static-analysis fixtures, sample links and distribution archive before merging the actual documentation/examples change. The fixed source-revision links currently work; use an existing revision for new sample links and plan tag-based links at an appropriate future release rather than moving v2.0.0.

This record proposes documentation and sample changes only. It does not implement or publish them.

## Documentation implementation candidate

The owner requested separate top-level chapters for composing extensions and native enum composites, in that order, and a linked table of contents. Useful patterns is now a top-level use-case-oriented chapter, retaining the four existing patterns and adding reuse of behavior through delegation and decisions based on combinations of enum cases. These two patterns show the application need and link to the dedicated implementation chapters. A decision table describes the cancellation rule; EnumComposite represents a single combination rather than a table.

Working with enums regardless of their type is a separate common-feature section. CurrencyFormatter remains in the presentation pattern with the original example and grouping behavior. The composite chapter explains routes, merged requirements, comparison policies, membership and typed domain subclasses. The runnable Composition/OrderStatusBadge.php example reuses the existing presentation definitions and asserts localized labels, badge colors and native case identity. No new EnumCase API is required. Historical documentation is unchanged. Keep this ADR Proposed until the documentation and sample have been reviewed.

## v3 release preparation (2026-12-03)

The documentation and executable composition example were reviewed and merged in PR #17; subsequent PRs #18, #20 and #21 aligned the examples with the reviewed API, coding style and namespaces. The implemented documentation approach is accepted for v3. Future concepts discussed in this record are not thereby accepted as public APIs. Earlier pending-review language records the state at that stage of the discussion.

## Follow-up (2026-12-07): utilities and abstractions

The documentation should distinguish two complementary aspects of EnumEx. Enum utilities provide a lightweight way to operate on native enums. Enum abstractions allow applications to compose meaning, context, behavior and structures around native cases. Reusable traits can extend an enum definition that the application owns; composition can add behavior around an existing enum without modifying its declaration. Inheritance remains available for domain-specific types. Prefer the smallest abstraction that expresses the intended contract.

The README improvement candidate in PR #29 pairs "Playing with bits" (the existing ByteUnit wrappers) with "Playing with combinations" (a domain-specific OrderState constructed from payment, stock and shipment cases). It demonstrates a native match expression alongside inherited membership and structural equality rather than presenting a multi-case match as a feature supplied by EnumEx. Keep the full FilePermission example in Useful patterns, avoid duplicate explanations, retain the author's presentation choices and provide an independently runnable example.

Practical examples should address genuine application needs, such as input lookup, selection, context-dependent presentation, projection or reusable domain behavior. Separate demonstrated use cases from claims of adoption of EnumEx or any proposed abstraction. Do not claim that a feature is unique without evidence, or copy another application's source merely to provide a sample. Compare native PHP and existing facilities first.

The README candidate remains subject to its own review. PR #30 separately explores subtype-aware composite construction; do not document an unaccepted or unreleased factory as part of an already released API. Consider showing both direct and two-stage factories in a subsequent approved documentation change after the construction contract is verified. The accepted v3 documentation decisions above are preserved; this follow-up does not accept any new public API.
