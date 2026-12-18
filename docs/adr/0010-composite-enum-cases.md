# ADR 0010: Explore a composite of native enum cases

- Status: Accepted (reviewed initial API for v3; future proposals remain open)
- Date: 2026-12-03
- Related: ADR 0001, 0004, 0006, 0007, 0008, 0009

## Context

EnumCase extends one native case while preserving that case's identity. EnumCollection represents the entire declared case set of one native enum and a wrapper factory. Additional state in an EnumCase subclass can include another enum or wrapper, but is() intentionally ignores that state. A predicate involving multiple enums can often be written as a native enum method or a helper; it does not by itself justify a new library abstraction.

The possible new value is to represent several native cases as one structured value, give the whole structure domain-specific behavior, and compare or select the structure according to an explicit contract. Examples include an order status and user role, departure and arrival countries, or selected permissions. The same enum type may occur multiple times (for example, origin and destination); restricting all components to different enum types would rule out valid domains.

## Naming and scope

Consider an independent extensible readonly class, provisionally EnumComposite or EnumCompound. Do not make it a subtype of EnumCase: its logical value and identity would differ. The owner currently favors Composite/Compound; the final name is open.

Other candidates discussed: EnumCombination (explicit combination), EnumTuple (ordered positional value), EnumSet (unordered unique set), EnumGroup, EnumBundle and EnumCases. Reserve EnumCases as a possible name for a future collection of arbitrary cases or wrappers, rather than consuming it for a structured combination. EnumTuple and EnumSet would imply only one of the possible structural contracts. EnumComposite is not a promise of the GoF Composite pattern. EnumTable is a separate candidate for a mapping from combinations to results, not a name for one combination.

Keep EnumCase, EnumCollection and their existing identity and lookup contracts unchanged. Do not add implicit flattening, mixing of unrelated wrappers, or multi-case identity to EnumCase.

## Structural policies

Two independent dimensions describe the intended comparison contract:

| Candidate type | Order matters | Duplicate cases allowed |
| --- | --- | --- |
| List (or Tuple) | Yes | Yes |
| OrderedSet | Yes | No |
| Multiset | No | Yes |
| Set | No | No |

The owner prefers Multiset over Bag. List is a plausible replacement for Tuple because the proposed general abstraction accepts an arbitrary number of components. Tuple often conveys fixed arity or positional roles, while List describes a sequence. OrderedSet is somewhat longer but makes the uniqueness requirement visible. In other APIs an ordered set can preserve iteration order while ignoring order in equality; here the intended policy is explicitly order-sensitive comparison, not merely preserving insertion order.

Alternative vocabularies considered: Sequence / UniqueSequence / Group / UniqueGroup; OrderedMultiset / OrderedSet / Multiset / Set; Ordered / OrderedUnique / Unordered / UnorderedUnique. Group and ordered multiset can have other established meanings, and pure policy labels may obscure duplicate behavior. These are alternatives, not additional public cases.

A native enum such as CompositeType (or a corresponding CompoundType) could describe the policy. For example, two bits encode the two dimensions independently:

```php
enum CompositeType: int {
    case List       = 0b11;
    case OrderedSet = 0b10;
    case Multiset   = 0b01;
    case Set        = 0b00;

    public function isOrderSensitive(): bool {
        return ($this->value & 0b10) !== 0;
    }

    public function allowsDuplicates(): bool {
        return ($this->value & 0b01) !== 0;
    }
}
```

The bit layout is illustrative, not a committed numeric contract. A pure enum with explicit match-based predicates is also possible. If binary flags are used, the owner prefers readable binary literals. Separate storage, iteration and equality semantics: ignoring order in a comparison need not discard input order for iteration. Duplicate handling for a uniqueness policy (reject, deduplicate, or another explicit approach) is unresolved. Avoid silently losing information before this is decided.

## Proposed construction API

Select the structure first, then supply its components. The owner prefers a two-stage builder/factory style rather than passing the type as the first argument of of().

```php
$composite = EnumComposite::as(CompositeType::List)
    ->of(
        Country::Japan,
        Country::France,
    );
```

The preposition-like name as() is preferred so far; with(), by(), using() and type() were considered. The intermediate object could be an immutable type-bound factory with of(UnitEnum ...$cases): EnumComposite. A separate public builder class is not yet required by this proposal. PHP permits keywords such as as/list in method names, but verify the proposed exact declarations and call syntax on supported PHP versions.

When the general API is stable, consider direct convenience factories:

```php
EnumComposite::list(Country::Japan, Country::France);
EnumComposite::orderedSet(Country::Japan, Country::France);
EnumComposite::multiset(Country::Japan, Country::France);
EnumComposite::set(Country::Japan, Country::France);
```

If Tuple is chosen instead, the corresponding direct convenience method would be tuple(). These shortcuts take cases directly and return the composite, not a builder requiring a subsequent of() call. Do not commit to adding shortcuts before the core construction API is settled. The dynamic type path should not require caller-side branching.

Subclasses could select their structure and constrain component types in a constructor or named factory, for example:

```php
final readonly class TravelRoute extends EnumComposite {

    public function __construct(Country $origin, Country $destination) {
        parent::__construct(
            CompositeType::List,
            $origin,
            $destination,
        );
    }
}
```

```php
final readonly class OrderStatusPolicy extends EnumComposite {

    public function __construct(OrderStatus $status, UserRole $role) {
        parent::__construct(
            CompositeType::Set,
            $status,
            $role,
        );
    }
}
```

These are sketches with a hypothetical protected parent constructor. The standard factory should construct the standard base object rather than accidentally invoking an arbitrary subclass constructor, as with EnumCase and EnumCollection. A separate builder cannot directly invoke a protected EnumComposite constructor; choose a legitimate construction mechanism (e.g. a closure created in the base class's scope or another deliberate internal factory boundary). Avoid making a constructor public solely to make the builder work. Validate named variadic arguments, visibility and generics before choosing a concrete implementation.

## Identity and comparison

The owner questions reusing is()/isNot() because this is structural comparison, not the single native-case identity of EnumCase. Prefer explicit comparison names. Candidates include equalsExactly() / equalsIgnoringOrder(), equalsOrdered() / equalsUnordered(), matchesExactly() / matchesIgnoringOrder(), hasSameSequence() / hasSameMembers(). The exact names remain open. equalsCompletely() was discussed, but equalsExactly() is more idiomatic for exact equality.

A possible contract, not yet accepted:

- equalsExactly(): compare the ordered sequence of retained cases, including multiplicity.
- equalsIgnoringOrder(): compare case multiplicities without considering order (not merely membership).
- An optional equals(): compare according to the selected structural policy, with different types comparing unequal. Decide whether a general equals() is actually useful or should be omitted in favor of explicit methods.

For example, reversing Japan and France changes an exact ordered comparison but not an order-insensitive one. Two occurrences of Japan must not compare equal to a single occurrence under multiset equality. A set policy may normalize or reject duplicate input, depending on the eventual contract. If normalization discards information, an exact comparison can only compare the retained representation; document this explicitly.

Compare original native enum cases by strict identity, never by raw backing value or case name alone. Different enum types can have identical names and backing values. Use one symmetric contract for comparisons across different subclasses; do not allow one operand's overridable order policy to make a->equals(b) disagree with b->equals(a). If policy-based equality exists, decide how structural type, subclass identity and additional context participate. A pair of explicit final comparison operations may be simpler than an overridable comparison hook.

## Possible operations and implementation considerations

An earlier exploratory EnumCases sketch stored a list, removed duplicates and compared set membership with is(). That sketch served to explore the idea, but should not be copied as the implementation: it discards duplicate multiplicities and assumes unordered equality.

Start from a list of original UnitEnum instances and preserve information unless the chosen structural policy requires otherwise. Candidate operations are unwrap() returning a list, count(), iteration, has(), hasAll(), hasAny(), and explicit structural comparisons. These names are not yet commitments. In particular, clarify whether hasAll(A, A) requires two occurrences or simply membership; if multiplicity matters, offer a deliberately specified operation. Consider a count-of-case query if warranted.

Questions to settle before implementation:

- Whether empty and singleton composites are meaningful; whether to allow arbitrary arity and heterogeneous types in the base class.
- Whether duplicate cases in Set/OrderedSet are rejected or normalized and whether duplicate enum *types* have any special meaning (normally distinct cases of one type should be allowed).
- Preserve insertion order versus canonical ordering; indexed/role-based access; output shapes and whether unwrap() is the right name.
- Compare sequence, multiset and set semantics consistently; define comparisons across policies and subclasses, and exact case identity even when backing values collide.
- Whether input should be only UnitEnum (preferred initial baseline) or also EnumCase wrappers; if wrappers are accepted, decide flattening versus retaining behavior. Do not assume either.
- Whether any values(), names(), canonical key, debug representation, serialization or map API is needed. Multiple components can have the same name/value, so existing EnumCase's scalar value() is not a suitable implicit contract.
- PHPDoc for heterogeneous variadics, typed subclass constructors/factories, readonly initialization, omitted parent constructor and exact lookup/iteration return types. Do not weaken existing EnumCase generics or introduce a custom analyzer plugin merely to express an appealing signature.
- Runtime complexity and a collision-free strict identity key for frequency comparisons if optimizing beyond a simple list. Do not add hashing, sorting, caching, or mutable set algebra prematurely.

## Future combinations and tables (separate scope)

A possible later abstraction could enumerate the Cartesian product of several enum types, wrap combinations using a typed factory, and filter the resulting domain objects. For example, four order statuses and three user roles give twelve possible pairs. A table abstraction could associate a result with a combination:

```php
$table->get(OrderStatus::Paid, UserRole::Admin);
```

EnumTable, EnumCasesCollection, or another name may be considered separately. A single composite is not a table. A table or product collection raises independent questions about dimensions, positional roles, laziness, combinatorial growth, keys, missing entries, type inference and duplicate axes. Do not implement it as part of the initial composite just because the concept is related. The lazy-view proposal in ADR 0008 remains deferred.

## Follow-up: compose independent order and duplicate policies (2026-12-03)

### Motivation

After the initial record, the owner observed that the two bits of CompositeType express independent properties. Instead of giving every combination a separate enum case (and inventing names such as UniqueSequence), the construction policy itself could be composed from two native enums. This is also a concrete illustration of why combining enum cases can be useful.

The current first-choice direction is:

```php
enum CompositeOrder {
    case Sensitive;
    case Insensitive;
}

enum CompositeDuplicates {
    case Preserve;
    case Remove;
    case Reject;
}
```

These names are the owner's current preference, not a finalized API. The earlier four-case CompositeType proposal above is retained as design history; the independent-policy approach is now the leading alternative to it. Neither has been implemented.

### Order policy

Sequence / Group was initially attractive, especially with a separate Unique / Multiple axis. However, Sequence implies order whereas Group only means a collection or grouping and does not necessarily imply an absence of order. Sequence / Collection has a similar problem. Bag already implies multiplicity, so it is not independent of the duplicate axis. Queue / Stack introduce FIFO / LIFO removal behavior, which is unrelated to this readonly composite. Ordered / Unordered is a familiar alternative but may suggest sorting or iteration order rather than equality. Significant / Insignificant was also considered.

CompositeOrder::Sensitive and CompositeOrder::Insensitive are preferred because the enum name supplies the subject and the case name describes whether order matters. The intended concern is order sensitivity in structural comparison, not sorting, FIFO/LIFO, or discarding insertion order. Both policies can retain the supplied sequence for iteration; exact storage and iteration contracts remain to be settled. Explicit exact and order-insensitive comparisons may remain useful, independently of any policy-based comparison.

### Duplicate policy: three construction behaviors

The original Unique / Multiple distinction describes the resulting structure, but does not tell callers what happens when they supply a repeated case. Allowed / Forbidden, with CompositeDuplication, suggests preserving or rejecting duplicates. Requiring callers to pre-deduplicate all dynamically obtained input would omit a useful third behavior.

Consider the following examples:

- A travel route Japan, France, Japan needs both occurrences of Japan. Removing the final occurrence changes the route.
- Requirements assembled from default and regional configuration may include IdentityVerification in both sources. One verification is enough; callers may not know the input in advance, so removing repetitions can be useful without throwing an exception.
- In an approval workflow where each stage must occur at most once, Manager, Accounting, Manager is a configuration error. Removing the second Manager silently would conceal that error.

Therefore the leading proposal explicitly distinguishes the following behaviors (A and B denote distinct native enum cases):

| CompositeDuplicates | Input A, B, A | Intended behavior |
| --- | --- | --- |
| Preserve | A, B, A | Retain all occurrences |
| Remove | A, B | Deduplicate by native case identity |
| Reject | Exception | Refuse input containing a repeated case |

The Remove example assumes first-occurrence retention, a natural provisional rule that still needs agreement. The specific exception class and message for Reject are open. Never confuse duplicate case identity with repeated enum types or equal backing values/names from different enum types. A and B can belong to the same enum type. Preserve and Reject must not silently discard input; Remove is explicitly requested normalization.

Naming alternatives discussed: Multiplicity (number of occurrences), Duplication (the phenomenon), Repetition (recurrence), Uniqueness and Distinctness (properties), Redundancy (implies unwanted excess), Occurrence and Frequency (counts). Unique / Multiple is a reasonable structural vocabulary; Multiple / Unique / StrictlyUnique could distinguish normalization and validation, but the latter two produce the same unique structure. CompositeDuplicates is a short, direct subject for the action names Preserve / Remove / Reject and is the current first choice.

### Two independent dimensions, six construction combinations

| CompositeOrder | Preserve | Remove | Reject |
| --- | --- | --- | --- |
| Sensitive | Sequence/List | Ordered unique sequence (normalize) | Ordered unique sequence (validate) |
| Insensitive | Multiset | Set (normalize) | Set (validate) |

This is six construction-policy combinations but still four structural categories: Remove and Reject both yield unique cases when construction succeeds. Do not introduce six named structures merely to describe how input is processed.

Order sensitivity is a structural comparison policy; duplicate handling is primarily a construction policy. Whether the latter needs to be retained on the resulting object is unresolved. In particular, two successful constructions using Remove and Reject with the same retained cases should not automatically be deemed unequal just because their construction histories differ; decide equality deliberately. If any later operation introduces cases, its duplicate policy must also be explicit. Keep the exact versus order-insensitive comparison contracts, multiplicities, strict case identity, and symmetry questions from the original record.

### Revised construction sketch

```php
$composite = EnumComposite::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Preserve,
)->of(
    Country::Japan,
    Country::France,
    Country::Japan,
);
```

For dynamic requirements:

```php
$requirements = EnumComposite::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(
    ...$defaultRequirements,
    ...$regionalRequirements,
);
```

A fluent alternative such as as(CompositeOrder::Sensitive)->with(CompositeDuplicates::Reject)->of(...) was discussed earlier. The two-argument as() sketch above demonstrates the preferred separation of policies from the cases; exact signatures, defaults, and whether fluent configuration is useful remain open. A subclass could select both policies in its own constructor. Preserve the earlier requirement that future shortcut factories accept cases directly rather than returning a builder. A shortcut implying uniqueness would need an explicit documented choice between Remove and Reject.

A separate readonly CompositeType value object containing the two enums was also considered. It might represent the combined policy if a real use warrants it, but it is not required by the two-argument API. Do not make CompositeType depend on constructing EnumComposite if EnumComposite itself requires CompositeType to construct; avoid circular initialization. The factored design is a useful example of composition without requiring the library to bootstrap itself.

### Default construction (follow-up proposal)

The owner also wants a default composite, rather than requiring every caller to choose both policies. A proposed default is Sensitive + Preserve: retain every supplied case in input order and give that order significance in structural comparison. This loses no information and does not reject a valid native case merely because it is repeated. The owner has requested a default; the particular pair remains a recommendation for confirmation.

```php
$composite = EnumComposite::of(
    Country::Japan,
    Country::France,
    Country::Japan,
);
```

This would be equivalent to as(CompositeOrder::Sensitive, CompositeDuplicates::Preserve)->of(...) and would align the standard factory with EnumCase::of() and EnumCollection::of(). The ordinary factory should construct the standard base instance rather than infer a subclass constructor.

A further candidate is to provide defaults on both parameters of as():

```php
public static function as(
    CompositeOrder $order = CompositeOrder::Sensitive,
    CompositeDuplicates $duplicates = CompositeDuplicates::Preserve,
): EnumCompositeBuilder;
```

Here EnumCompositeBuilder is only a provisional return type. This permits either positional order selection or named selection of the duplicate policy:

```php
EnumComposite::as(CompositeOrder::Insensitive)
    ->of(...$cases);

EnumComposite::as(duplicates: CompositeDuplicates::Remove)
    ->of(...$cases);
```

An immutable builder and a direct factory should use the same construction and validation path. Do not confuse the default behavior with a shortcut that promises unique cases. The default pair, named-argument labels, as() signature and intermediate type still require agreement and verification; no implementation is authorized here.

### Additional validation and open decisions

Before implementation, decide whether the independent-policy proposal supersedes the four-case CompositeType design; confirm names, input normalization order, exception contract, defaults (or require both policies), equality across construction histories, and where the policies live. Verify all six combinations, including repeated identical cases from multiple unpacked arrays, distinct cases with colliding names/backing values, order reversals, first-occurrence retention if adopted, duplicate rejection, and equality of retained representations constructed by different routes. Do not introduce runtime code, aliases, or a release on the basis of this follow-up alone.

## Validation and next decisions

Before requesting an implementation, settle naming, structural and construction policies (including the independent-policy follow-up), duplicate normalization/rejection, construction boundaries and the equality/membership contracts. Prefer a small executable prototype or domain examples to demonstrate benefit beyond native methods, ordinary value objects and the existing wrapper/collection abstractions.

Test order-sensitive reversal; repeated cases; differing multiplicities; distinct enum types with equal names/values; empty/singleton inputs if allowed; duplicate policy; readonly construction; symmetric comparisons across policies/subclasses; pure/int-backed/string-backed cases; and generic inference. Add supported PHP 8.4/8.5 tests, runnable examples and migration/documentation review if the feature is accepted. Do not publish a version or commit to a compatibility policy before scope is agreed.

This record captures an exploration after v2.0.0, not an accepted public API or a release plan. No runtime changes are authorized by this ADR.

## Initial implementation candidate (2026-12-03)

The owner selected EnumComposite and requested implementation. The draft uses CompositeOrder and CompositeDuplicates rather than CompositeType. The following are implementation choices for review, not released API:

- Standard factories of() and as()->of() both use Sensitive + Preserve by default. The immutable EnumCompositeBuilder receives a construction closure from the base class scope. Factories return the standard base instance, even when called through a subclass.
- The base accepts zero or more UnitEnum cases, including heterogeneous types and repeated types. Named variadic keys are discarded. Both order policies preserve input order; Remove retains the first occurrence, Reject throws InvalidArgumentException. Duplicate detection uses strict native identity.
- unwrap() returns a list; at() uses zero-based indexes and throws OutOfBoundsException on missing indexes. Countable and IteratorAggregate expose the retained sequence. Missing parent initialization throws LogicException.
- hasAll() requires every requested occurrence (including repeated targets); zero targets is true. hasAny() requires any target; zero targets is false. has() checks exact native case identity.
- equalsExactly() compares retained sequence; equalsIgnoringOrder() compares multiplicities by singleton object identity. Both ignore policies and subclass state. equals() requires matching order policies and chooses the corresponding explicit comparison, ensuring symmetry. The duplicate policy is construction-only and is not retained or compared.
- The initial draft exposes UnitEnum types instead of promising heterogeneous tuple inference. Domain subclasses can provide typed properties. Type-based retrieval, convenience factories, wrapper input, table and lazy views are deferred.

Tests and executable examples accompany the draft. Keep this ADR Proposed until the API is reviewed and accepted.

## Native serialization boundary (review follow-up)

Independent review found that PHP's default native object restoration bypasses the constructor and can populate the private array with sparse keys, non-enum elements or references. The readonly property and its PHPDoc list contract do not independently guarantee these invariants on restoration.

The owner chose to defer native serialization support. Both __serialize() and __unserialize() are final and throw LogicException, including on subclasses. This closes the ordinary object-format restoration path without introducing a persistence contract or silently altering the stored cases. Regression tests cover standard and derived objects, valid-looking pre-hook object state, sparse and invalid lists, and referenced entries.

Future persistence design should be driven by actual use cases. Explicit domain snapshots and JSON encoding are alternatives to native PHP serialization; the snapshot schema, validation and restoration contracts, subclass state, and versioning remain open. Do not redesign EnumCollection factories or the inheritance model merely to accommodate serialization. Existing EnumCase, EnumCollection and Class-based Enum behavior is outside this change. The builder remains a construction helper rather than a persisted value.

The ADR remains Proposed pending acceptance of the reviewed implementation.

## Empty-state predicates (follow-up)

The owner selected isEmpty() and isNotEmpty() for EnumComposite and EnumCollection. These are complementary predicates on the retained cases and declared native cases, respectively; the collection predicates do not invoke the wrapper factory. Membership is separate from emptiness: hasAny() with no targets is false and hasAll() with no targets is true, even when the composite itself is empty. Static counterparts on the native trait and class-based enum are outside this change. Future immutable operations that add cases may warrant retaining the duplicate policy; the update and equality contracts remain open.

## Independent re-review follow-up

- PHPStan 2.3.7 recognizes the possibility of uninitialized properties when custom serialization hooks are present, even when those hooks always throw. The two now-unused local ignores in unwrap() are removed. The isset() guard, LogicException contract, missing-parent runtime coverage and Composite CI analysis scope remain unchanged.
- The owner approved retaining the final EnumCollection emptiness predicates despite the potential collision with methods declared in downstream subclasses of v2.0.0. This is a real backward-compatibility risk, not a defect in the predicates themselves. Document the migration requirement and account for the incompatibility when selecting the release version; the version is not decided here. No static counterparts are added in this change.
- A subclass that explicitly implements PHP's legacy Serializable interface can restore a legacy C record through its own unserialize() method without invoking the inherited final __unserialize() hook. The owner chose to leave that legacy path outside the supported contract rather than add final public serialize()/unserialize() methods solely to prohibit it. The README and PHPDoc distinguish ordinary object-format rejection from unsupported legacy subclass behavior. No guarantee is made that arbitrary subclass-defined restoration mechanisms are blocked. The existing regression tests continue to cover the supported rejection boundary.

The ADR remains Proposed pending final review and acceptance.

## v3 release preparation (2026-12-03)

The reviewed initial implementation and review follow-ups in PR #17 are accepted for v3, including the two independent construction policies, lossless defaults, structural comparisons, empty-state predicates and native serialization boundary. PR #20 reorganized declarations without changing the method contracts; PR #21 moved the composite types to Extension/Composite (ADR 0012). Earlier proposed alternatives and pending-review statements are historical. Specialized composite contracts, convenience factories, immutable updates, serialization support, type-based retrieval, wrapper input, tables and lazy views remain deferred or open; this acceptance does not commit to them.

## Follow-up: opt-in inherited composite factories (implementation candidate)

The inherited-factory exploration in PR #24 motivates natural of() and as()->of() calls for domain-specific subclasses. This follow-up is a scoped implementation candidate for EnumComposite, pending review and maintainer acceptance. It does not change the released v3 contract or settle the separate EnumCase and EnumCollection questions.

The candidate preserves the base factory implementation and the behavior of existing subclasses that inherit it. Remove final only from the two base construction entry points to permit explicit opt-in. Add InheritedCompositeFactories in the Extension/Composite namespace, not the native enum trait namespace: the new trait is for composite classes. Its final public of() returns static, and its as() returns a builder parameterized by the called subtype. A protected abstract createComposite() hook receives the two optional policy arguments and a normalized list of native cases, and returns static. The hook defines the actual constructor call, input contract and defaults; it is not a universal variadic constructor.

The builder becomes covariantly generic in its produced composite. Its runtime of() signature and immutability are preserved. Standard as() still selects Sensitive + Preserve by default and returns a builder for the standard class. Opted-in as() distinguishes unspecified policies (null) from explicit Sensitive and Preserve, since a domain subclass may have different defaults or fixed policies. Domain hooks must honor explicit policies or reject incompatible ones when of() constructs the value. They must validate arity and roles and preserve input except as required by the selected duplicate policy. No change is made to equality, storage, membership, serialization, or duplicate semantics.

An opt-in trait avoids reinterpreting existing subclass-qualified factory calls and avoids unsafe new static constructor assumptions. The cost is an explicit trait and construction hook for each different domain constructor contract, and the public variadic signature does not statically guarantee a heterogeneous fixed-arity tuple. Typed constructors remain available. The base methods are no longer final, which relaxes the extension contract and allows other compatible overrides; the new public trait name and builder PHPDoc template also expand the API surface. Evaluate these trade-offs and PHPStan inference before accepting the candidate. The existing standard behavior must remain covered by regression tests.

The candidate is independent of the README showcase change. After acceptance, update the proposed broader inherited-factory ADR as appropriate and consider a separate README example update. No release version or changes to the other abstractions are selected here.

### Review follow-up

The independent architecture review of PR #30 supports the scoped opt-in candidate and recommends coverage of further-derived classes and an explicit trusted hook boundary. Both opted-in factory paths check base initialization using the existing final unwrap() operation before returning a composite. The hook remains responsible for domain invariants and honoring or rejecting explicit policies. Do not duplicate the constructor's duplicate-handling algorithm or retain construction-only policy state to audit the hook. Verify second-level late static binding, reusable builder binding and an independently overridden child hook. The broader ADR 0013 remains Proposed until the maintainer accepts the scoped design; other abstractions remain undecided.

## Follow-up: retained policies and factory defaults (2026-12-11)

The maintainer requested that both applied policies remain inspectable on each composite, and that factory defaults be declared in as() rather than resolved by nullable construction hooks. This follow-up supersedes the earlier choice not to retain duplicate policy state and the nullable portion of the inherited-factory candidate. Implementation is authorized; independent review and release remain separate.

- Store both policies in readonly instances. Expose orderPolicy() and duplicatesPolicy() as typed accessors. Retain order() as a compatibility alias. A general policy map or class-keyed lookup is unnecessary for the two independent policy dimensions.
- The retained duplicate policy describes how supplied occurrences were handled. It is not a construction report and cannot establish actual removals, original counts, or the completeness of input. Construction provenance remains an independent exploration.
- Keep the structural equality contracts: equals() compares the order policy and retained cases; equalsExactly() and equalsIgnoringOrder() compare the retained cases independently of policies. The duplicate policy does not participate in these methods. PHP native object comparison (==) does compare the added property; this observable difference and possible subclass name collisions with the new final accessors must be considered for release compatibility.
- The standard of() delegates to the standard as()->of() path, retaining the base-instance contract. Both as() parameters have concrete defaults, Sensitive and Preserve. The opt-in of() delegates to static::as()->of(), with the same library defaults unless a subtype overrides as(). No separate default constants are needed.
- Allow compatible overrides of the opted-in as() to declare subtype defaults, and provide a protected final createCompositeBuilder() helper that preserves the subtype-aware builder and base-initialization check. Further-derived classes inherit or override as() and the construction hook as appropriate. The hook receives concrete policies and validates them; it no longer resolves null. Explicit null is rejected by the native parameter types. This changes the previously unreleased trait's contract.
- Preserve the existing duplicate handling, iteration, equality, named argument labels, validation timing, typed constructors, and serialization boundary. The hook remains responsible for domain invariants. No new generic policy abstraction or immutable update operation is introduced.

Alternatives considered: nullable policies resolved by each hook, overridable default constants, and a class-keyed policies accessor. Keeping defaults in as() avoids repeating default resolution in every hook. Individual typed accessors avoid a new aggregate abstraction and dynamic return type. The change does not resolve the broader EnumCase or EnumCollection inherited-factory proposals.

Update the executable examples and relevant tests/fixtures, including custom defaults, further-derived classes, builder reuse, all six policy pairs, equality across duplicate policies, missing-parent checks, and non-nullable inputs. The TourPattern showcase redesign is a separate change. Independent verification and release acceptance are pending.

### Compatibility review follow-up

The independent review of PR #42 reproduced class-declaration failures when existing subclasses define methods now reserved by the final orderPolicy() and duplicatesPolicy() accessors. It also confirmed that storing the duplicate policy changes native PHP object comparison (==) without changing equals(). The maintainer explicitly accepts these compatibility effects for the scoped change rather than weakening the accessors or redesigning policy inspection. Existing subclasses with conflicting method names must rename those methods before upgrading; consumers should use the explicit structural comparison methods for structural equality. Retain order() for compatibility. The release version and release authorization remain separate decisions.
