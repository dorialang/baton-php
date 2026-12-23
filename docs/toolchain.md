# Toolchain Discovery and Validation

Baton normally runs the compiler bundled in the same Doria toolchain distribution. Selection is deterministic so a machine-global compiler cannot silently change a project's behavior.

## Discovery order

Baton evaluates compiler sources in this order:

1. An explicit `--compiler <path>` development override.
2. The `doriac` component recorded in the installed `toolchain.json`.
3. A `doriac` executable beside Baton.
4. `BATON_DORIAC`.
5. `PATH`.

The disposable PHP bootstrap automatically enables steps 4 and 5 so ordinary
`baton check`, `baton build`, and `baton run` commands exercise the intended
workflow without development-only flags. The Pre-Stage-45 Doria-native Baton
owns final public distribution policy after the mandatory parity-gated cutover.

## Bootstrap Baton runtime discovery

The public `baton` launcher has a stricter, fixed discovery rule: it resolves `libexec/doria/php/bin/php` (or `php.exe`) relative to its own installed toolchain root and starts `libexec/doria/baton.phar` with `-n`. It never consults `PATH`, `PHPRC`, `PHP_INI_SCAN_DIR`, a Composer installation, or project files to select or configure PHP.

Unlike the compiler development overrides below, there is no environment-variable or command-line override for the public Baton runtime. Source-checkout development continues to use `php bin/baton`; installed toolchains use only the bundled runtime. See [Private Baton runtime](runtime.md) for the build and isolation contract.

This runtime-discovery contract applies only to PHP-bootstrap prereleases. At
the Pre-Stage-45 cutover, installed `bin/baton` becomes the native Doria
executable and the PHAR, Composer payload, PHP launcher, and private runtime are
removed. Compiler discovery and verification remain behaviorally compatible
through the shared transition fixtures. The unsuffixed `2026.03.1` release
cannot use the bootstrap runtime layout.

Examples for source development:

```bash
php bin/baton doctor --compiler /absolute/path/to/doriac
BATON_DORIAC=/absolute/path/to/doriac php bin/baton check
```

An explicit path can live anywhere. No sibling repository layout is assumed.
The path must name a compiled `doriac` artifact. A repository launcher that
executes `cargo run` is useful for deliberate compiler development, but it is
not an installed compiler and must not be linked into a machine-global tool
name. Doria contributors refresh the compiler and language server into Cargo's
cross-platform install root after each delivered stage, slice, or beat.

## Compiler identity

Every selected compiler must successfully answer:

```bash
doriac --version --json
```

Baton bounds this identity probe. A selected executable that cannot answer
promptly is rejected instead of being allowed to hold a Cargo workspace lock or
leave an editor waiting indefinitely.

Baton also recognizes and rejects Doria's repository `bin/doriac` source
launcher before starting it. The launcher remains available by its explicit
repository path for compiler development, but it cannot stand in for a compiled
toolchain component.

Schema 1 contains:

```json
{
  "schema": 1,
  "component": "doriac",
  "toolchainVersion": "2026.03.1-canary",
  "target": "linux-x86_64",
  "commit": "<source-commit>"
}
```

Baton rejects:

- invalid JSON or an unsupported schema;
- a component that does not identify itself as `doriac`;
- a toolchain CalVer mismatch;
- a platform or architecture mismatch;
- missing identity fields.

## Installed manifest

An installed toolchain records its exact components in `toolchain.json`:

```json
{
  "schema": 1,
  "toolchainVersion": "2026.03.1-canary",
  "channel": "canary",
  "platform": "linux",
  "architecture": "x86_64",
  "components": {
    "doriac": {
      "version": "2026.03.1-canary",
      "path": "bin/doriac",
      "sha256": "<64 lowercase hexadecimal characters>"
    },
    "doria-lsp": {
      "version": "2026.03.1-canary",
      "path": "bin/doria-lsp",
      "sha256": "<64 lowercase hexadecimal characters>"
    }
  }
}
```

Component paths must be relative and remain inside the toolchain root. Baton validates the manifest version, toolchain version, host platform, architecture, compiler version, and compiler SHA-256 digest before execution.
The language-server component must carry the same toolchain version, remain
inside the toolchain root, and match its recorded digest.

Each component also records the source `commit` it was built from, and
`batonCommit` records Baton's own.

An installed Baton runs from `libexec/doria/baton.phar` and finds
`toolchain.json` at the root of the toolchain that contains it.

`toolchain.json` is internal distribution metadata. It is not a Doria project manifest, package lockfile, or dependency resolver input.

## Diagnostics

`baton doctor` reports Baton and toolchain versions, release channel, executable
and runtime paths, host identity, the selected compiler, `doria-lsp`, manifest
and hash status, and writable build and cache locations using `PASS`, `WARNING`,
and `FAIL`.

Compiler identity alone is not a health check. `doctor` also compiles a fixed
minimal Doria program for the native host target, verifies that `doriac`
produced an executable, and reports the first structured compiler diagnostic if
the runtime archive or linker is unavailable. It never parses human diagnostic
text or user source during this probe.

The command can run outside a Doria project and must not print secrets or unrelated environment values.
Outside a project, the build-location check is a warning rather than a failure.
When source development uses `--compiler` instead of an installed manifest,
component hashes, `doria-lsp`, and the private runtime cannot be verified and
are reported as warnings.

`doctor` also reports the Git executable and version when available, the global
Baton dependency-cache location and writability, invocation-scoped offline
policy, and current-project lockfile presence. Missing Git is a warning because
dependency-free and path-only projects remain fully usable. A missing
`pkg-config` is a warning for the same reason: only native libraries declared
with `pkg-config` need it.

The cache check follows the host convention:

- `%LOCALAPPDATA%\Doria\Baton\Cache` on Windows;
- `~/Library/Caches/Doria/Baton` on macOS;
- `$XDG_CACHE_HOME/doria/baton`, or `~/.cache/doria/baton`, on Linux.

Typical failures use Baton diagnostics:

| Code | Meaning |
| --- | --- |
| `B0201` | The selected compiler identity is incompatible |
| `B0202` | No acceptable compiler was found |
| `B0203` | The compiler process could not be started |
| `B0204` | The host or installed toolchain manifest is invalid |

The correction is to install a matching Doria toolchain or provide an exact compatible compiler artifact during development—not to rename an unrelated executable.

## Native libraries

Doria links programs with the C toolchain of the system, and a program that
calls a C library links with it the same way. Installing the C toolchain that
`baton doctor` checks is enough for libraries declared with `system`, `library`,
or `framework` in [`[native-libraries]`](project-manifest.md#native-libraries).

### pkg-config

A library declared with `pkg-config = "zlib"` needs two things on the machine
that builds the program:

- the `pkg-config` command on `PATH`;
- the development package of the library, which installs a `zlib.pc` file.

On Debian and Ubuntu:

```bash
sudo apt-get install pkg-config zlib1g-dev
```

When a library is installed in a folder of its own, add the folder that holds
its `.pc` file to `PKG_CONFIG_PATH`. `pkg-config --modversion zlib` prints a
version once the library is found.

Baton runs `pkg-config --modversion <name>` and `pkg-config --libs <name>` and
accepts these answers:

| Answer | Meaning |
| --- | --- |
| `-l<name>` | A library to link |
| `-L<folder>` | An absolute folder to search |
| `-framework <name>` | A framework, on macOS |
| An absolute path to a `.a`, `.so`, `.dylib`, `.tbd`, or `.lib` file | A library file to link |

Baton stops at any other answer, such as `-pthread`, and names the option and
the library. Name the library itself with `system` or `library` in that case.

| Code | Meaning |
| --- | --- |
| `B0323` | `pkg-config` is not installed |
| `B0324` | `pkg-config` does not know the library, or did not answer |
| `B0325` | `pkg-config` asked for an option Baton does not accept |
| `B0326` | `pkg-config` named no library to link |

## Project build-plan boundary

For manifest schema 2, Baton invokes the selected compiler with a deterministic
compiler build-plan schema 2. The plan contains the selected package target,
namespace mappings, source scopes, source identities, package roots, and exact
normal dependency edges for the complete locked graph, with the unsafe policy and
native libraries of each package; `doriac` still owns
Doria parsing and semantics. Schema-1 projects keep their historical direct
`doriac check <entry>` and `doriac compile <entry>` invocation.

The build plan is machine-local and written beneath the selected target's
managed build directory. It is not `toolchain.json`, `build.json`, or a package
lockfile. See [Compiler build plans](build-plan.md).

## Project tooling boundary

`baton project --json --development --offline` emits the complete local project
inventory consumed by `doria-lsp`. The language server invokes Baton
asynchronously, consumes the strict JSON document, and overlays unsaved editor
buffers on the supplied compiler graph. It does not parse `Baton.toml`,
`Baton.lock`, processor responses, or Baton's private inventory.

Tooling resolves Baton through an explicit development setting,
`DORIA_BATON_PATH`, a sibling installed toolchain component, then `baton` on
`PATH`. This does not imply or search for a mutable sibling repository checkout.
