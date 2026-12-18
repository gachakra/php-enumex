# ADR 0015: Explore homogeneous enum sets

- Status: Proposed
- Date: 2026-12-07
- Related: ADR 0007, 0008, 0010, 0014, 0016

## Context

A finite native enum type supplies a natural universe for a set: permissions, supported languages, payment methods, delivery regions or selected feature categories. Applications may need to compare selections, combine grants, find common capabilities or identify missing requirements without assigning numeric bit values. These tasks differ from obtaining all declared cases or attaching behavior to a single case.

EnumComposite already supports order-insensitive comparison and unique retained cases through its existing policies. It also permits heterogeneous input and represents general case structures. EnumCollection represents all declared cases with a wrapper factory. Neither should be changed into a mathematical set simply to share an API.

## Candidate contract

Explore an independent readonly EnumSet parameterized by one native enum type. Membership uses strict native case identity, regardless of name or backing value. Members are unique, and order does not participate in set equality. A deterministic iteration order may still be useful; choose whether to preserve insertion order or declaration order, and specify it independently of equality.

A typed empty set must retain its enum type. For example, an empty Permission set and an empty Country set have different domain universes. Treat them as unequal in the proposed contract, even though neither contains members. Define runtime validation for all factories and operations; PHPDoc generics alone do not prevent mixing unrelated enum types.

Illustrative construction:

~~~php
$editor = EnumSet::of(
    Permission::class,
    Permission::Read,
    Permission::Write,
);

$publisher = EnumSet::of(
    Permission::class,
    Permission::Read,
    Permission::Publish,
);

$editor->union($publisher);              // Read, Write, Publish
$editor->intersect($publisher);          // Read
$editor->difference($publisher);         // Write
$editor->symmetricDifference($publisher); // Write, Publish
~~~

This signature is only a sketch. Compare an explicit class-string plus cases with two-stage construction, a typed empty factory and inference from nonempty input. Preserve the enum type when an operation removes every member. A class-string parameter can widen incorrectly if inferred together with unrelated cases; verify inference and runtime enforcement separately.

## Operations worth evaluating

- Membership: has(), hasAll(), hasAny(), isEmpty(), isNotEmpty(), count(), iteration and unwrap().
- Equality and relations: equals(), isSubsetOf(), isSupersetOf(), isDisjointWith().
- Set algebra: union(), intersect(), difference(), symmetricDifference().
- Immutable updates: with(), without().
- Universe-based construction and complement: all() and complement() over the declaration of the originating enum type.

The operation names, argument contracts and final return types are not selected. Union and other set-valued operations should not mutate either operand. Determine how operands from different enum types are rejected; do not silently mix or coerce them. For complement, the universe is the declared enum cases, not a filtered input sequence.

A mathematical set contains no duplicates, but duplicate handling during construction is a separate decision. Compare normalization of repeated inputs with an explicit rejection policy when duplicates indicate a configuration error. Do not expose an order policy merely to mirror EnumComposite: order sensitivity would change the intended abstraction. An operation that relies on positions belongs to a different contract.

## Relationship to other abstractions

EnumSet should accept native cases as its initial candidate, not wrappers whose context could be discarded silently. EnumCases may retain ordered or contextual elements for selection and projection. EnumComposite may represent multiple dimensions or repeated occurrences, including two instances of the same country in a route. EnumFlags, if explored, would instead model a bit representation and its encoding, including unknown bits, zero, masks and overlapping values. A set should not require an int-backed enum or a fixed bit width.

Prefer an independent abstraction over inheriting EnumComposite. Internal reuse is an implementation decision, not a reason to make the public contracts identical. Before implementation, recheck current native PHP enum-set proposals or capabilities and compare existing PHP libraries; use a standard facility if it satisfies the required contract.

## Validation and status

Exercise pure and int/string-backed enums, distinct enum types with matching case names or values, empty declarations and typed empty sets, duplicate input, all membership and equality boundaries, mismatched operands, ordering, complements and set algebra laws. Check native identity, readonly behavior, construction/serialization invariants and PHPStan/Psalm type preservation. Compare practical usage against EnumComposite, arrays and native language facilities.

No EnumSet API, inheritance hierarchy, duplicate input policy, storage implementation or release priority is accepted yet. This record does not authorize implementation.
