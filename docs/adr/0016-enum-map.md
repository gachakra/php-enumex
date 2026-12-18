# ADR 0016: Explore enum-keyed value mappings

- Status: Proposed
- Date: 2026-12-07
- Related: ADR 0004, 0006, 0011, 0014, 0015, 0017

## Context

Applications associate enum cases with arbitrary data: translated labels, configuration, limits, implementation factories, strategies or rule handlers. A native match expression, attribute, ordinary array or application service may already be sufficient. A separate map abstraction would be justified where the association itself needs a typed, reusable contract, not merely because an enum is used to select a result.

The existing nameToValue(), nameToCase(), nameToElement(), valueToName(), valueToCase() and valueToElement() operations are explicit projections with established key and collision semantics. They are not a general mutable or immutable enum-keyed map. A general projection may also intentionally discard the case association.

## Candidate contract

Explore EnumMap<TCase, TValue> as an association between cases of a declared native enum type and values of an independently chosen type. Preserve original native case identity. PHP arrays cannot use enum objects directly as ordinary array keys, so consider an explicit internal representation or a suitable native facility rather than conflating identity with a backing value or case name.

An illustrative application-owned mapping might associate DeliveryMethod cases with typed rate policies or Strategy factories. A direct match is preferable for a small fixed rule. A reusable map may be useful for configurable or independently assembled associations, for iteration over case/value pairs, or for checking whether the configuration covers all required cases.

Establish the contract for complete and partial maps; an absent entry differs from an entry containing null. Decide whether those modes require separate types, a validation operation or a construction policy. Consider duplicate key input, invalid keys, merge conflicts, explicit replacement, ordering and deterministic iteration. Decide whether case keys are exposed as pairs, whether a PHP array projection can be supplied safely, and whether a map is immutable in its associations without claiming that arbitrary stored values are deeply immutable.

## Boundaries

- EnumCollection wraps all declared cases through a factory; it does not store an arbitrary per-case value assignment.
- EnumCases selection and projection operate on elements; a projected result need not retain an enum key.
- EnumSet represents membership rather than arbitrary associated values.
- EnumTable explores associations indexed by multiple case dimensions, not by a single case.
- Keep service construction and dependency injection in application-owned factories or strategies. Do not turn a map into a service locator or a generalized metadata framework.

## Validation and status

Compare direct match, array, existing explicit projections and a map in representative use cases. Verify case identity, collisions, completeness, empty maps, missing/null distinction, invalid keys, iteration, named and positional input, type inference and runtime enforcement. Determine mutability and persistence contracts deliberately.

No public factory signature, missing-entry operation, representation, equality, mapping semantics or implementation is accepted. Consider this independently of EnumTable and of any future changes to existing mapping APIs.
