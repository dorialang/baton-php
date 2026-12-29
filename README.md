<div align="center">
  <img src="res/images/doria-app-icon-warm.svg" alt="Doria Logo" width="200" height="200">

# Baton

**The project manager and toolchain driver for the Doria programming language.**

</div>

---

Baton gives Doria projects one consistent command-line workflow. It creates projects, validates manifests, selects the compiler shipped with the active Doria toolchain, and coordinates checking, building, and running programs without taking ownership of language semantics.

## Quick start

Install the newest development build of the Doria toolchain for your user account.

On macOS or Linux:

```bash
curl -fsSL https://github.com/dorialang/baton-php/releases/download/canary/install.sh | sh
```

On Windows, in PowerShell:

```powershell
irm https://github.com/dorialang/baton-php/releases/download/canary/install.ps1 | iex
```

The installer puts `baton`, `doriac`, and `doria-lsp` in `~/.doria` and adds them
to your `PATH`. Doria links programs with your system's C toolchain; if it is
missing, the installer prints the command that installs it. Run the same command
again to update.

To remove Doria, delete `~/.doria` and the line that loads it from your shell's
startup file, or its `Path` entry on Windows.

Open a new terminal, then create and run a project:

```bash
baton new hello-doria
cd hello-doria
baton run
```

A PHP-bootstrap prerelease contains Baton, `doriac`, `doria-lsp`, and Baton's
isolated private runtime. After the mandatory native cutover, production
toolchains contain the Doria-native Baton executable, `doriac`, and `doria-lsp`
with no Baton PHP payload. Neither layout requires Rust, Cargo, system PHP,
Composer, or a repository checkout.

Run `baton doctor` after installation to verify component versions and hashes,
host compatibility, a real native compiler/runtime/linker probe, and writable
project/cache locations. Bootstrap prereleases also verify their private
runtime.

## Commands

| Command | Purpose |
| --- | --- |
| `baton new <name>` | Create a Doria binary project |
| `baton check` | Type-check the current project without producing a binary |
| `baton build` | Build the current project using the development profile |
| `baton build --release` | Build an optimized release artifact |
| `baton run -- [args...]` | Build and run the project, forwarding program arguments |
| `baton install` | Install the exact locked dependency graph, or create its first lock |
| `baton add <package> ...` | Add and lock a normal path or Git dependency |
| `baton remove <package>` | Remove a direct normal dependency and update the lock |
| `baton update [package ...]` | Deliberately refresh all or selected dependency resolutions |
| `baton fetch [package ...]` | Acquire exact locked content without editing project files |
| `baton test [--filter <text>]` | Discover low-level and behavioral tests from compiler metadata and run each in a fresh process |
| `baton tree [--development]` | Show the exact locked dependency tree |
| `baton why <package> [--development]` | Explain every locked path to a package |
| `baton audit unsafe` | List the unsafe code of the project and its dependencies with its file and line |
| `baton project --json [--development] --offline` | Emit the local project inventory used by tooling |
| `--binary <name>` | Select a declared binary for `check`, `build`, `run`, or `audit unsafe` |
| `--library` | Select the declared library for `check`, `audit unsafe`, or source-only `build` |
| `baton doctor` | Report and verify the installed toolchain |
| `baton version` | Print Baton and compiler versions |

Baton searches the current directory and its parents for `Baton.toml`, so project commands also work from a subdirectory.

Use `baton run --release` to run the release profile. Everything after `--` is passed to the program unchanged:

```bash
baton run -- --port 8080 "two words"
```

A normal run displays only the program's output. Use `-v`, `-vv`, or `-vvv` to include compiler and build details; build failures are always shown.

## Project layout

`baton new hello-doria` creates:

```text
hello-doria/
├── Baton.toml
├── src/
│   └── main.doria
└── tests/
```

The project manifest is deliberately small:

```toml
manifest-version = 2

[package]
name = "hello-doria"
version = "0.1.0"
edition = "2026"
publishable = false
kind = "binary"
entry = "src/main.doria"

[autoload.namespaces]
"" = "src/"

[autoload-dev.namespaces]
"Tests\\" = "tests/"
```

`baton test` finds the tests in `tests/`. Normal builds leave that directory out.

Package versions use SemVer. Doria toolchain releases use CalVer, such as `2026.03.1` or `2026.03.1-canary`; the two version domains are independent.

Schema-2 build artifacts are written beneath
`build/<host-target>/<profile>/<target-name>/`. Baton never uses Cargo's
`target/` convention for Doria project output. Existing schema-1 projects keep
their historical non-target-scoped layout.

Each profile directory also contains `build.json`, recording the package, package version, toolchain, target, and profile that produced the artifact.

See [Project manifest](docs/project-manifest.md) for the field contract and path rules.

## Package-system contract

Stage 33 is complete in this bootstrap. Strict manifest schema 2 now covers
compile-time source discovery, explicit targets, path and Git sources,
workspaces, development dependencies, processors, tests, graph inspection, and
deterministic project inventory. Standalone schema-1 manifests and locks retain
their exact historical behavior; workspaces use lock schema 2.

Stage 33 implements and exercises that complete product contract in this
disposable bootstrap. It does not make PHP Baton's permanent implementation.
After the required Doria tooling foundations land, the mandatory Pre-Stage-45
transition parity-ports the frozen behavior to the clean `dorialang/baton`
repository. The unsuffixed `2026.03.1` release is blocked until production
toolchains use the native Baton executable and carry no Baton PHP runtime.

The Native Testing Foundation is complete. Compiler-owned expectations run
through `baton test` without Baton parsing Doria source or human diagnostics.
Baton strictly decodes the compiler/runtime-owned DORIAO2, DORIAO3, and DORIAO4
outcome records, classifies each isolated process as passed, assertion failed,
unexpected checked Error, fatal panic, or abnormal process failure, and reports
compiler-authored suite hierarchy in source order. Collection and checked-Error
expectations use the same structured boundary; Stage 34 is now the next language
stage.

See [Phase F package and dependency model](docs/phase-f-package-and-dependency-model.md)
for the complete target contract and its current-state boundary.

## Toolchain integrity

Baton prefers the compiler recorded in the installed `toolchain.json`, then a compiler shipped beside Baton. It does not silently substitute an unrelated `doriac` from `PATH`.

Before invoking the compiler, Baton verifies its machine-readable identity, toolchain version, platform, architecture, and—when selected through the installed manifest—its SHA-256 digest. Compiler diagnostics and exit codes pass through unchanged.

See [Toolchain discovery and validation](docs/toolchain.md) for the complete selection order and development overrides.

## Repository boundaries

Until the native cutover, this repository owns:

- the Baton command-line experience;
- `Baton.toml` loading and project discovery;
- project templates and build layout;
- compiler discovery and safe process invocation;
- private runtime packaging;
- prerelease Doria toolchain assembly and distribution tests.

The [`dorialang/doria`](https://github.com/dorialang/doria) repository owns the language, compiler, and compiler component artifacts. The [`dorialang/doria-language-server`](https://github.com/dorialang/doria-language-server) repository owns `doria-lsp` and editor integrations.

The clean `dorialang/baton` repository will own the production Doria-native
Baton, templates, and complete toolchain releases after the parity-gated
Pre-Stage-45 transition. This repository then freezes as historical bootstrap
and compatibility reference.

Read [Architecture](docs/architecture.md) for the component and ownership model.

## Documentation

- [Project manifest](docs/project-manifest.md)
- [Package targets](docs/targets.md)
- [Source discovery](docs/source-discovery.md)
- [Compiler build plans](docs/build-plan.md)
- [Dependencies](docs/dependencies.md)
- [Lockfile](docs/lockfile.md)
- [Dependency cache](docs/dependency-cache.md)
- [Offline operation](docs/offline.md)
- [Workspaces](docs/workspaces.md)
- [Testing](docs/testing.md)
- [Attribute processors](docs/processors.md)
- [Project inventory](docs/project-inventory.md)
- [Incremental inventory](docs/incremental-inventory.md)
- [Phase F package and dependency model](docs/phase-f-package-and-dependency-model.md)
- [Toolchain discovery and validation](docs/toolchain.md)
- [Private Baton runtime](docs/runtime.md)
- [Architecture](docs/architecture.md)
- [Release process](docs/releasing.md)
- [Development plan](docs/baton-php-development-plan.md)
- [Changelog](CHANGELOG.md)
- [Contributing](CONTRIBUTING.md)
- [Security policy](SECURITY.md)

## Contributing

Baton's source-development workflow uses PHP 8.4 and Composer 2. These are contributor requirements only; they are not user installation requirements. See [CONTRIBUTING.md](CONTRIBUTING.md) for setup, validation, and compiler-integration guidance.

## License

Apache License 2.0. See [LICENSE](LICENSE).
Third-party components retain their own licenses and notices.
