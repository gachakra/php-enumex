# ADR 0018: Validate PHP contracts without distorting native PHP design

- Status: Proposed (additional analyzer evaluation)
- Date: 2026-12-07
- Related: ADR 0006, 0007, 0010, 0011

## Context

EnumEx is a PHP library, not a library designed around one static analyzer. Its APIs propagate native enum identity, concrete wrapper types, factories and heterogeneous structures. Accurate PHPDoc generics and inference are valuable consumer-facing contracts, alongside the native runtime guarantees.

The existing validation workflow uses PHPUnit, executable examples and PHPStan fixtures, including deliberately invalid calls. These cover different responsibilities. A passing static analysis run does not prove runtime behavior, and passing runtime tests do not prove that a consumer's IDE or analyzer can infer the intended result type.

The documented dynamic first-class callable case shows that PHPStan 2.3.7 and Psalm 7.24.1 previously inferred different signatures. The existing empty-enum fixture also contains narrowly identified analyzer diagnostics. During development of the opt-in composite factory candidate, PHPStan 2.3.7 reported a return-type mismatch between static and a concrete final consuming class in an internal closure. Removing a redundant closure return annotation retained the typed construction hook and builder inference; the candidate's CI then passed. This is evidence about those specific cases and revisions, not a general ranking of the analyzers or a confirmed upstream root cause. See the existing [static analysis notes](../static-analysis/README.md) and PR #30 for details.

## Principles

Preserve native PHP semantics, domain invariants, intentional API contracts and natural code. Treat analyzer findings as evidence to investigate. Fix real type or contract errors rather than suppressing them. Prefer a locally justified annotation or a simplification that preserves the actual contract when a limitation of an analyzer is demonstrated. Do not redesign a public API, invent a runtime abstraction or remove a meaningful type check solely to satisfy one analyzer.

Keep positive and negative fixtures for consumer-facing generic inference, including factories, wrapper types, native enum identity, empty cases and builder result types. Where practical, verify the same contract independently using another analyzer's supported assertion mechanism. Analyzer-specific annotations and diagnostic allowances must be precise, documented with their rationale and version, and periodically rechecked. Do not establish a blanket baseline that hides newly introduced problems.

## Proposal: evaluate Psalm alongside PHPStan

Keep the current PHPStan checks in place. Evaluate Psalm as a separate development-only tool and initially as an informational CI job. Select a reproducible version compatible with supported PHP versions and check its dependencies and installation method. Avoid introducing a runtime Composer dependency or changing the distribution boundary for analysis tooling.

Begin with the existing collection, selection and composite inference fixtures, plus the documented difficult cases. Adapt fixture assertions as necessary without weakening the shared semantic expectations. Record actual analyzer versions, examined revisions, runtime outcomes, diagnostics and unresolved discrepancies. Distinguish genuine errors, known false positives, unsupported or different analyzer conventions, and untested cases. Agreement between analyzers is useful evidence, not a vote that decides correctness.

Decide whether Psalm should become a required CI check only after evaluation of coverage, maintenance cost, meaningful incremental findings and the handling of existing diagnostics. Do not delay an unrelated maintenance release solely for this evaluation. Use the supported PHP versions in runtime verification and confirm compatibility of each analyzer's execution environment independently.

## Upstream reports

When a suspected analyzer issue remains, reduce it to an independent minimal example, verify native PHP behavior and expected type contracts, check reproduction on an appropriate current analyzer version and search existing issues. Record the distinction between a suspected false positive and a demonstrated defect. Seek maintainer approval before external posting. Do not include private project material, credentials, sensitive environment information or unrelated application code.

## Consequences and status

This proposal reinforces the existing practice of respecting PHP's native design and validating runtime and static contracts separately. It proposes comparative Psalm evaluation; it does not install Psalm, change required checks, adopt a diagnostic baseline, authorize upstream posting or guarantee analyzer compatibility. Final tooling decisions and any release impact remain subject to verification and maintainer approval.
