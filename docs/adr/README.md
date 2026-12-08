# Architecture decision records

These records capture the motivation and decisions behind PHP EnumEx, including the v2 architecture and the v3 changes. They distinguish accepted decisions from proposals and preserve the historical design discussion. An accepted decision does not by itself publish a release.

| ADR | Decision | Status |
| --- | --- | --- |
| [0001](0001-compose-native-enum-behavior.md) | Compose behavior around native enums | Accepted |
| [0002](0002-separate-case-and-collection.md) | Separate case and collection abstractions | Accepted; partially superseded by 0006 |
| [0003](0003-factories-and-instance-collections.md) | Hide standard implementations behind factories; use instance collections | Accepted; partially superseded by 0006 |
| [0004](0004-stable-identity-and-values.md) | Keep case identity and values stable; allow presentation to vary | Accepted; partially superseded by 0006 |
| [0005](0005-v2-migration-and-validation.md) | Isolate the v2 redesign and validate it before release | Accepted; partially superseded by 0006 |
| [0006](0006-unify-pure-and-backed-apis.md) | Unify pure and backed enum APIs | Accepted |
| [0007](0007-selection-api.md) | Separate general and explicit array selection | Accepted |
| [0008](0008-lazy-collection-view.md) | Consider a lazy collection view | Proposed |
| [0009](0009-documentation-and-extension-composition.md) | Explain common enum behavior and composition through useful examples | Accepted |
| [0010](0010-composite-enum-cases.md) | Explore a composite of native enum cases | Accepted |
| [0011](0011-mapping-and-qualified-formatting.md) | Explicit mapping and qualified formatting APIs | Accepted |
| [0012](0012-organize-native-enum-extensions.md) | Organize native enum extensions by concept | Accepted |
| [0013](0013-inherited-construction-factories.md) | Consider inherited construction factories | Proposed |

Accepted means the architectural direction has been agreed. Open implementation details are identified separately and must not be treated as finalized API contracts. Amend or supersede these records when decisions change.

## Further design proposals

| ADR | Decision | Status |
| --- | --- | --- |
| [0014](0014-enum-cases-and-projection.md) | Explore selected enum cases and projection | Proposed |
| [0015](0015-enum-set.md) | Explore homogeneous enum sets | Proposed |
| [0016](0016-enum-map.md) | Explore enum-keyed value mappings | Proposed |
| [0017](0017-enum-table.md) | Explore mappings over combinations of enum cases | Proposed |
| [0018](0018-static-analysis-strategy.md) | Validate PHP contracts without distorting native PHP design | Proposed |
