# ADR 0014: Explore selected enum cases and projection

- Status: Proposed
- Date: 2026-12-07
- Related: ADR 0006, 0007, 0008, 0009, 0011, 0015, 0016

## Context

EnumCollection represents all declared cases of one native enum type and the policy for producing their wrappers. Its existing selection operations return arrays or generators of selected elements. Neither a filtered array nor a generator is a new EnumCollection: it does not represent the entire declaration. The native enum traits provide a lighter entry point that operates on native cases.

Typical application tasks include choosing visible statuses, excluding pagination keys when saving search conditions, and producing translated option labels, logical values and display metadata for different UI or API contexts. Native arrays, generators, ordinary DTOs and application-level collections already serve many of these tasks. The question is whether an enum-specific result abstraction offers sufficient additional value, not whether another collection API can be built.

## Candidate: EnumCases

Explore EnumCases as a typed, possibly independently constructed sequence or collection of selected enum elements, rather than as a replacement for EnumCollection. Its principal purpose would be to retain enum-specific type information and behavior across selection and subsequent operations.

An illustrative API, not a commitment:

~~~php
$selected = $collection->select()
    ->except([OrderStatus::Cancelled])
    ->filter(fn ($status) => $status->isVisible())
    ->reject(fn ($status) => $status->isCompleted());
~~~

The existing filter(), reject(), only() and except() operations continue to return their documented array results. The name select() and the returned type above are exploratory; an explicit conversion from existing results, an independent factory or a view could be preferable. Do not change a released return type to introduce this abstraction.

Potential operations include selection, traversal, reordering and terminal materialization. Consider whether they operate on native UnitEnum cases, existing EnumCase wrappers, or both. Preserving wrappers may retain presentation or contextual behavior that would be lost by unwrapping and reconstructing them. Avoid automatically flattening wrappers or equating objects merely because they wrap the same native case.

Decide whether the abstraction is homogeneous in the originating enum type, what the generic parameters represent, whether mixed wrapper types are useful, and whether an empty result retains the originating type. Decide sequence and key semantics, duplicate occurrences, equality if needed, and whether construction from arbitrary cases or wrappers is justified. Do not assume that an ordered sequence has the uniqueness or equality contract of EnumSet.

## Projection

Selection preserves a subset of the elements; projection maps elements to potentially unrelated values. The following is a candidate use case, not a released API:

~~~php
$options = $collection->map(
    fn (OrderStatusPresentation $status) => [
        'value' => $status->value(),
        'label' => $status->label(),
        'color' => $status->color(),
    ],
);
~~~

The target is a UI-oriented data structure, not an EnumCollection or necessarily an EnumCases instance. Compare the existing explicit name/value/case/element mapping operations in ADR 0011, ordinary PHP transformations, and a generic map operation. Do not introduce a generic collection of arbitrary values solely to make projection fluent. Consider array and generator terminals first. EnumMap, which retains a case-to-value association as a distinct value, is explored separately in ADR 0016.

Keep the logical value and identity of the native case separate from the presentation label, color, locale and other context. A whitelist of enum-defined keys does not validate the input values, authorize the operation or determine the domain meaning of those keys.

## Evaluation strategy

EnumCases describes the elements and their contract; lazy evaluation describes when a computation happens. These are independent. ADR 0008 remains a proposal. Compare a materialized result with a repeatable lazy view and a one-shot iterator. Establish traversal, evaluation order, key preservation, short-circuit behavior, factory invocation count, exceptions and any caching policy. Readonly alone does not make captured closures pure or guarantee replayable results.

## Boundaries and alternatives

- EnumCollection: all declared cases of one enum and their wrapper factory.
- EnumCases: candidate for selected elements and enum-specific operations.
- EnumSet: candidate for a homogeneous mathematical set of native cases.
- EnumComposite: retained case structure, possibly heterogeneous, with explicit comparison and construction policies.
- Ordinary PHP arrays, iterables and application collections: use these when an extra abstraction has no material benefit.

Do not choose inheritance among these types merely to reuse methods. Consider composition or small internal utilities only when actual contracts coincide. A native enum trait should not be required for wrapping an existing external enum. Class-based enums retain their independent contracts.

## Questions and validation before implementation

Compare representative presentation, query-key selection and repeated selection examples using existing APIs with the proposed ones. Establish the target element and result types, empty results, key collisions, ordering, duplicates and runtime enforcement, and test positive and negative PHPStan/Psalm inference, replay, factory invocation and exception behavior on supported PHP versions. Determine the interaction with EnumSet and existing collection operations before accepting a design. No implementation, API names, evaluation strategy or release version is approved by this record.
