# ADR 0013: Consider inherited construction factories

- Status: Proposed
- Date: 2026-12-03
- Related: [ADR 0003](0003-factories-and-instance-collections.md), [ADR 0006](0006-unify-pure-and-backed-apis.md), [ADR 0010](0010-composite-enum-cases.md), [ADR 0012](0012-organize-native-enum-extensions.md)

## Context

EnumEx v3 provides three extensible readonly abstractions: EnumCase, EnumCollection and EnumComposite. Their standard factories intentionally create the standard class, even when invoked through a subclass. ADR 0006 established this contract to avoid assuming that domain-specific subclasses have the same constructor as the base class.

EnumComposite extends this approach to a two-stage construction API: of() uses the lossless default policies, while as() selects the policies and returns a reusable EnumCompositeBuilder whose of() creates a standard composite. The builder stores a closure, not a composite instance. EnumCollection also uses a two-stage API: of() selects an enum and wrapCasesAs() returns a standard collection with a replacement wrapper factory.

Inheritance remains useful for domain-specific constructors, typed properties and behavior. Consider whether natural inherited factories can construct such subclasses without requiring each subclass to repeat factory plumbing, while retaining explicit construction contracts.

## Current contract (v3.0.0)

| Entry point | Result |
| --- | --- |
| EnumCase::of(UnitEnum $case) | Standard EnumCase |
| EnumCollection::of(string $enumClass) | Standard EnumCollection using the standard case factory |
| EnumCollection::wrapCasesAs(Closure $factory) | New standard collection over the same enum with a replacement factory |
| EnumComposite::of(UnitEnum ...$cases) | Standard EnumComposite; Sensitive + Preserve |
| EnumComposite::as($order, $duplicates)->of(...$cases) | Standard EnumComposite with the supplied policies |

The base entry points are final and use new self (directly or through a builder closure). Subclasses may define their own public constructors or distinct named factories. For example, a domain-specific composite can accept an OrderStatus and UserRole and pass its chosen policies to the protected parent constructor.

The existing behavior remains accepted and supported. This record does not supersede it or authorize an implementation change.

## Design goal

Explore a construction API that supports natural subclass-specific creation, including the two-stage composite factory where appropriate. Separate the type being constructed, the accepted input contract, the construction mechanism, and policy selection. Preserve the standard factory behavior or explicitly identify and justify any compatibility change.

## Alternatives to evaluate

1. Keep the standard factories unchanged and use explicit domain-specific constructors or differently named factories. This preserves compatibility and permits precise argument types, but may require repeated subclass-specific factory code.
2. Use late static binding (new static). This is concise when subclasses share the base constructor contract. It is not a general solution for constructors with narrower types, different parameter counts, additional context or fixed policies.
3. Delegate construction to an explicit overridable protected static hook, potentially returning static. A final public factory could delegate to that hook; the composite builder could capture the same construction path and become generic in its result type. This is a candidate, not an agreed API. A hook with a broad signature still requires an honest strategy for validating domain-specific input and must not silently ignore supplied policies.
4. Provide a distinct opt-in subclass-oriented entry point or construction adapter while retaining the standard factories. Evaluate the additional API surface against compatibility, readability and type inference.
5. Allow subclasses to override public factories. Removing final alone does not permit narrowing UnitEnum or variadic arguments to incompatible fixed domain-specific signatures. Evaluate PHP method compatibility and substitutability before considering this option.

## Constraints and questions

- Preserve the native case identity, strict logical values, readonly initialization and constructor invariants. Do not use uninitialized objects or reflection to bypass constructors.
- A subtype may need a typed fixed-arity constructor, extra state, or a fixed enum type or fixed composite policies. Decide whether a proposed factory supports these use cases and how invalid input is reported. Do not promise arbitrary subclass construction.
- For a composite with fixed policies, decide how explicit caller-supplied policies and default arguments interact. Never silently replace an explicit order or duplicate policy. Keep retained input order, duplicate handling and equality semantics unchanged.
- Consider whether a builder can represent the eventual subtype and its valid input contract accurately in native types and PHPDoc. A generic result type does not by itself enforce a heterogeneous fixed-arity argument list.
- Treat EnumCollection::wrapCasesAs() separately: replacing the element factory may invalidate a subclass's declared element type or behavior. Preserve the existing two-stage generic inference and exact-case validation.
- Distinguish standard factory calls from inherited calls. Existing subclass-qualified factory calls currently return base instances. Changing these results, return types, finality or accepted inputs may affect released applications and analyzer contracts.
- Evaluate whether all three abstractions actually need the same construction mechanism. Do not introduce a shared abstraction solely for uniform naming.
- Define validation and tests for standard and inherited calls, direct and builder creation, typed and context-bearing subclasses, policy conflicts, invalid inputs, named arguments, PHPStan inference, and PHP 8.4/8.5 compatibility.

## Status and next steps

No implementation is selected. First establish representative use cases and the public construction contract; compare alternatives against the released v3 behavior and verify native PHP and static-analysis constraints. If a change is approved, update or supersede the relevant accepted ADRs, determine the appropriate release version, and align implementation, tests, PHPDoc and documentation. README changes require owner approval under AGENTS.md.

## Composite-specific follow-up (2026-12-11)

The opt-in EnumComposite implementation in PR #30 is being refined before release. The maintainer selected non-nullable policies, retained applied policies, and defaults declared by as(), as recorded in [ADR 0010](0010-composite-enum-cases.md#follow-up-retained-policies-and-factory-defaults-2026-12-11). The trait's of() delegates to the called subtype's as(), which can be overridden to select domain defaults. A protected builder helper preserves the shared construction path. This is a scoped composite implementation decision under review, not acceptance of inherited factories for the other abstractions. Earlier descriptions of the released v3.0.0 contract remain historical.
