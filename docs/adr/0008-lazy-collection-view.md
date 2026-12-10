# ADR 0008: Consider a lazy collection view

- Status: Proposed (deferred)
- Date: 2026-12-02

## Context

The iterate family returns generators directly. A separate lazy collection view could reuse operation names and compose them without materializing intermediate arrays.

```php
$collection->lazy()->filter($selector);
$collection->lazy()->reject($selector);
$collection->lazy()->only($targets);
$collection->lazy()->except($targets);
```

Laravel LazyCollection, Ruby Enumerable#lazy and Kotlin asSequence provide related patterns. A lazy view is a different abstraction from a single generator.

## Decision

Retain iterate, iterateFilter, iterateReject, iterateOnly and iterateExcept in v2. Do not rename them to lazy* or introduce lazy() in this change. Reserve lazy() as a possible future entry point, not a committed API.

## Open questions

- Return type, traversal/replay semantics and terminal materialization.
- Chaining, key preservation, evaluation order and short-circuit behavior.
- Generic type inference, wrapper factory evaluation and cache policy.
- Applicability to native traits and Class-based Enum.
- Whether the extra abstraction provides sufficient practical benefit for small enum collections.

## Follow-up (2026-12-07): selection and projection results

The proposed lazy view is related to, but distinct from, the question of how to represent selected enum elements and project them to other types. [ADR 0014](0014-enum-cases-and-projection.md) explores EnumCases, typed selection results and projection in more detail. A materialized sequence and a lazy view are alternative evaluation strategies; neither is accepted by this follow-up. Existing array and generator selection contracts remain unchanged.
