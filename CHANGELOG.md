# Changelog

All notable changes to Baton are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Doria toolchain releases use CalVer; package versions inside `Baton.toml` use SemVer.

## [Unreleased]

### Added

- Strict manifest schema 2 support with typed local and scoped package identity,
  SemVer validation, the 2026 edition, publishability rules, shorthand and
  explicit package targets, and unambiguous `--binary`/`--library` selection.
- Compile-time main and development autoload discovery with simple or advanced
  namespace mappings, deterministic include/exclude matching, exact-case and
  symlink containment checks, and stable source identities.
- `[native-libraries]` in `Baton.toml`: link C libraries found through
  pkg-config, on the system, in the package, or as a macOS framework, including
  those of dependencies. Build receipts record what was found.
- `unsafe = "deny"` in `[package]`, which refuses unsafe code in that package.
- `baton audit unsafe`, which lists the unsafe code of a project and its
  dependencies: package, file, line, kind, and name.
- `windows-subsystem` on binary targets, which chooses a console or window
  program on Windows.
- `baton doctor` reports the installed `pkg-config`.
- Compiler build-plan schema 2 emission for schema-2 projects, target-scoped
  build layouts, deterministic build receipts, and source-only library builds.
- Atomic processor-generated source publication with strict provenance and stale-output validation.
- The Baton command boundary and Doria-style diagnostics.
- Project creation with a versioned `Baton.toml` and accepted Doria template.
- Upward project discovery and `baton check`.
- Deterministic development and release builds through `baton build`.
- Build-and-run orchestration with program stream, argument, and exit-code forwarding.
- Full toolchain health reporting through `baton doctor`, including language-server integrity and writable-location checks.
- A pinned, statically linked private PHP runtime for every supported toolchain target.
- Relative POSIX and Windows launchers that disable ini loading and never fall back to system PHP.
- Production PHAR assembly with SHA-256 signatures and generated dependency and licence inventories.
- Safe compiler invocation with argument vectors and exit-code forwarding.
- Deterministic compiler discovery, machine-readable identity checks, host validation, and installed-component hash verification.
- `baton doctor` and `baton version` toolchain reporting.
- Cross-platform PHPUnit, PHPStan, and CI coverage.
- Normal path and Git dependencies with strict SemVer constraints, one-version
  graph resolution, source-substitution and cycle diagnostics.
- Deterministic `Baton.lock`, exact Git pinning, a global content-addressed cache,
  centralized offline operation, and transactional `install`, `add`, `remove`,
  `update`, and `fetch` workflows.
- Multi-package compiler plans and lock/path identity in build receipts.
- Virtual and package-bearing workspaces with deterministic member discovery,
  package selection, and strict workspace lock schema 2.
- Development dependencies and processor dependencies using the same typed path
  and Git source model as normal dependencies.
- Compiler-metadata-driven `baton test`, one dispatcher compilation per package,
  and one fresh process per selected test.
- Strict metadata-schema-3 discovery unifying low-level `#[Test]` functions and
  nested behavioral tests, with stable identity dispatch and display-name filtering.
- Native Testing Slice 2 compiler-owned core `expect` and `fail` assertions through the existing
  isolated test-process boundary, including generic failure reporting, raw
  failed-output replay, and continuation to later tests without source or
  assertion-outcome parsing in Baton.
- Native Testing Slice 3 strict DORIAO2/DORIAO3/DORIAO4 outcome decoding,
  five-category classification, compiler-authored hierarchy reporting,
  source-order filtering, and structured collection/Error assertion details.
- `baton tree`, `baton why`, and deterministic `baton project --json` tooling inventory.
- Private content-hashed project, processor, generated-source, and test inventory.
- Installers for macOS, Linux, and Windows that verify the toolchain archive,
  install it for the current user, and add it to `PATH`.
- A Toolchain workflow that builds every supported target, installs each archive
  on a clean machine, and publishes the result as the `canary` prerelease.

### Fixed

- An installed Baton now finds its own `toolchain.json`, so it always runs the
  compiler it was shipped with. It used to select the first `doriac` on `PATH`.
- `baton test --package` works when another workspace member that the package
  depends on has development dependencies of its own; it used to stop with
  `E0676`. Its build plan, and the inventory of
  `baton project --development --package`, no longer contain the development
  sources of members that are only dependencies.

### Changed

- Schema-2 projects need a `doriac` that reads build-plan schema 2. An earlier
  compiler, selected with `--compiler`, stops with `E0676`.
- `baton new` now creates a schema-2 local, non-publishable binary project.
- Existing schema-1 projects retain their exact manifest interpretation,
  compiler invocation, command behavior, and build layout.
- Schema-2 dependency declarations now separate transport from location:
  `source = "git"` uses `url`, while `source = "path"` uses `path`. The former
  `git =` spelling is rejected with migration guidance.
- Compiler warnings reach the user when `baton test` discovers and compiles
  tests and when a processor's metadata and binary are built. A successful
  compilation used to discard the compiler's diagnostics there.

### Deferred

- Nested/composable workspaces, package registries, verified archives,
  publishing, processor sandboxing, recursive processors, and parallel tests.
- The mandatory Pre-Stage-45 parity port from this PHP bootstrap to native Baton.
