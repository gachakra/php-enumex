# ADR 0017: Explore mappings over combinations of enum cases

- Status: Proposed
- Date: 2026-12-07
- Related: ADR 0009, 0010, 0014, 0016

## Context

A combination of several independent enum dimensions can determine a label, policy, rate or strategy. For example, payment, stock and shipment states can determine an order's readiness for dispatch. A domain-specific EnumComposite represents one such structured value and can provide behavior; it is not a mapping of every possible combination.

A small fixed rule is naturally expressed by PHP match:

~~~php
return match ([$payment, $stock, $shipment]) {
    [PaymentStatus::Paid, StockStatus::Reserved, ShipmentStatus::Pending] => 'Ready to ship',
    default => 'Requires attention',
};
~~~

A separate table may offer value for dynamically assembled decision rules, reuse across consumers, explicit coverage validation, or lookups where the association is itself domain data. Do not infer widespread use or uniqueness of a proposed abstraction merely from plausible examples.

## Candidate: EnumTable

Explore a table associating a combination of native cases with an arbitrary result. For example, a domain-defined capability may depend on a provider, a currency and a payment method; a table may associate those dimensions with a fee, availability rule or implementation strategy. This is a fictional problem model, not a claim about a real provider's supported combinations.

An illustrative lookup, not an API commitment:

~~~php
$table->get(
    PaymentStatus::Paid,
    StockStatus::Reserved,
    ShipmentStatus::Pending,
);
~~~

The dimension schema and tuple roles need a distinct contract. Same-type dimensions may be meaningful (origin and destination); different axes do not imply different enum classes. Consider positional identity, named axes, repeated cases, missing or extra components, and whether table keys should be constructed from an EnumComposite, a typed tuple or a dedicated key representation. Do not assume an order-insensitive composite can identify all role-sensitive table entries. Native case identity must not be replaced by raw names or backing values.

A table may be sparse or complete. Explicitly distinguish an absent entry, a null result and a deliberate default. Consider conflicting assignments, fallback rules, iteration and whether any wildcard or priority mechanism is actually needed. A table is a mapping, not necessarily a Cartesian-product generator; enumerating every combination grows with the product of the dimension cardinalities. Coverage checks and lazy traversal should be deliberate and bounded.

## Alternatives and boundaries

- Native match, a typed readonly class, a domain service, or nested maps may be more readable and sufficient.
- EnumComposite represents one structured value with comparison semantics, not a collection of decision rules.
- EnumMap represents an association indexed by a single native case.
- A Cartesian-product view enumerates combinations; it does not necessarily associate results with them.
- Domain policies, authorization, validity of a particular combination and external integration behavior remain with application code.

## Validation and status

Compare actual application-shaped examples with native PHP first. Establish dimension contracts, key identity, duplicate/conflict handling, coverage, missing/null/default semantics, complexity limits, generics and runtime validation before choosing an API. Include cases with repeated enum types and role-sensitive ordering. No table, product view, wildcard engine, implementation order or release commitment is accepted by this record.
