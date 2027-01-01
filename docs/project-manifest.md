# Project Manifest

Every Baton project is rooted by `Baton.toml`. Baton searches the current
directory and its parents for that file, parses it as inert TOML data, and rejects
unknown fields.

## Schema 2

New local projects use schema 2:

```toml
manifest-version = 2

[package]
name = "hello"
version = "0.1.0"
edition = "2026"
publishable = false
kind = "binary"
entry = "src/main.doria"

[autoload.namespaces]
"" = "src/"
```

An unscoped name is local and must explicitly set `publishable = false`. Its
compiler identity is `local/<name>`; `local` is reserved as a scoped vendor.
User-facing output continues to use the manifest name. A scoped
`vendor/package` name defaults to publishable and may explicitly set either
publishability value. Package versions are strict SemVer; the required edition
is the string `"2026"`.

The package-level `kind = "binary"` and `entry` fields are the one-binary
shorthand. The target name is the final package-name segment. Packages needing
a library or several binaries use explicit targets instead:

```toml
[targets.library]
name = "blog"

[[targets.binary]]
name = "web"
entry = "src/web.doria"

[[targets.binary]]
name = "worker"
entry = "src/worker.doria"
```

The shorthand and explicit targets are mutually exclusive. Target names are
unique lowercase filesystem-safe slugs. There is no default-target field and no
generic `--target` selector. A binary can also set `windows-subsystem`. See
[Package targets](targets.md).

## Autoload Mappings

Main and development source roots are explicit:

```toml
[autoload.namespaces]
"Acme\\Blog\\" = "src/"

[autoload-dev.namespaces]
"Acme\\Blog\\Tests\\" = {
    path = "tests/",
    include = ["**/*.doria"],
    exclude = ["**/Fixtures/**"],
}
```

The string form uses `include = ["**/*.doria"]` and no exclusions. Prefixes
use exact PascalCase segments and folded acronyms, end in `\`, and remain
independent of package identity. The empty prefix maps the root namespace.
Paths are project-relative and contained. Patterns support only `*`, `?`, and
`**`; exclude wins.

Ordinary `check`, `build`, and `run` activate main sources only. Development
sources are inventoried but become active only for tests or explicit
development tooling. See [Source discovery](source-discovery.md).

## Dependencies And Processors

Schema 2 separates source transport from source location. `source` is required.
Path sources use `path`; Git sources use `url` and exactly one of `rev`, `tag`,
or `branch`. Either may add a `version` constraint.

```toml
[dependencies]
"acme/core" = { source = "path", path = "../core", version = "^1.0" }
"acme/log" = { source = "git", url = "ssh://git@github.com/acme/log.git", rev = "7de4..." }

[dev-dependencies]
"acme/test-support" = { source = "path", path = "../test-support" }

[processors]
"acme/routes" = {
    source = "git",
    url = "https://github.com/acme/routes.git",
    tag = "v1.2.0",
    binary = "routes",
    attributes = ["Acme\\Metadata\\Route"],
}
```

The former `git = "..."` locator is rejected with a diagnostic showing
`source = "git"` and `url = "..."`; it is not a permanent alias. See
[Dependencies](dependencies.md) and [Attribute processors](processors.md).

## Native Libraries

A package that calls a C library names it in source with `#[Library("zlib")]`
and says where each system finds it in `[native-libraries.<name>]`:

```toml
[native-libraries.zlib]
link = "dynamic"
linux = { pkg-config = "zlib" }
macos = { system = "z" }
windows = { library = "zlib", search-paths = ["native/windows/lib"], runtime-files = ["native/windows/bin/zlib1.dll"] }

[native-libraries.appkit]
macos = { framework = "AppKit" }
```

The entries are `linux`, `macos`, and `windows`. Baton reads the one for the
system it builds on. A system without an entry has no such library, which
matters only when the program calls it there. Each entry uses one of these
forms:

| Form | Use it for |
| --- | --- |
| `pkg-config = "name"` | A library installed with a pkg-config package. Baton asks `pkg-config` how to link it. |
| `system = "name"` | A library the linker already finds. `system = "z"` links `libz`. |
| `library = "name"` with `search-paths` | A library that ships with the package. `search-paths` lists the package folders that hold it. |
| `framework = "name"` | A macOS framework. |

`runtime-files` goes with `library` and lists files the program loads when it
runs, such as a DLL. They are placed in the folder of the built program, where
the program finds them.

`link = "dynamic"`, the default, loads the library when the program runs.
`link = "static"` builds the library into the program.

Search paths and runtime files are package paths and follow the rules in
[Paths and versions](#paths-and-versions). Library names use letters, digits,
`_`, `-`, `+`, and `.`, and start with a letter, digit, or `_`.

Baton looks for native libraries when it runs `baton build`, `baton run`, and
`baton test`. `baton check` only checks source, so it works on a machine that
does not have them. The build receipt records what Baton found. See
[pkg-config](toolchain.md#pkg-config) and
[native libraries of dependencies](dependencies.md#native-libraries).

## Unsafe Code

Code that calls C is unsafe: the compiler cannot check what happens on the
other side. A package refuses all unsafe code with one setting:

```toml
[package]
name = "acme/reports"
version = "1.0.0"
edition = "2026"
unsafe = "deny"
```

`baton check` and `baton build` then report every unsafe block, unsafe function,
and C declaration in the package's own files. The package can still call the
safe functions of a dependency that uses C, because every package keeps its own
setting. The default is `unsafe = "allow"`.

### List Unsafe Code

Before you ship a program, or when you add a dependency, see how much of it the
compiler cannot check for you:

```console
$ baton audit unsafe
acme/reports
  src/export.doria:18  unsafe context

acme/zlib
  src/Zlib.doria:9   C declaration    crc32
  src/Zlib.doria:14  unsafe function  checksumOf
  src/Zlib.doria:27  unsafe context

4 unsafe parts. Checked 12 sources in 2 packages.
```

Each line gives the file inside the package, the line, the kind of unsafe code,
and the name when the code declares one:

| Kind | What it is |
| --- | --- |
| `unsafe context` | `unsafe { ... }` or `unsafe(...)` |
| `unsafe function` | A function that must be called from an unsafe context |
| `C declaration` | One function of an `extern "C"` block |
| `C struct or union` | A type with the memory layout that C uses |
| `function C can call` | An `extern "C"` function written in Doria |

The list covers every target of the project, its development and generated
sources, all its dependencies, and the [processors](processors.md) that run
during a build. `--binary <name>` or `--library` limits it to one target. In a
workspace, `--package <name>` selects a member and `--workspace` covers all of
them.

A dependency's own tests and programs are never part of your project. When a
package has such sources, the list ends with their number under `Not checked`.
To see their unsafe code, run `baton audit unsafe` in that package.

The compiler reads the whole project, so the project must pass `baton check`.
The C libraries do not have to be installed. Finding unsafe code is a normal
result, and the command then exits with status 0.

## Workspace

`[workspace]` declares a required `members` array. A manifest without
`[package]` is a virtual root; one with `[package]` makes the root the implicit
`.` member. Members keep independent package and `internal` boundaries and share
one workspace-root lock. See [Workspaces](workspaces.md).

## Schema 1 Compatibility

Existing schema-1 projects retain their exact historical meaning:

```toml
manifest-version = 1

[package]
name = "hello-doria"
version = "0.1.0"
kind = "binary"
entry = "src/main.doria"
```

Schema 1 has one explicit binary entry, no edition, publishability, autoload,
targets, dependency tables, lockfile semantics, workspace, or processors. It
continues to invoke `doriac check <entry>` and
`doriac compile <entry> --target native`; it is never reinterpreted as schema 2.

## Paths And Versions

Entry, mapping, and native library paths resolve from the directory containing
`Baton.toml`.
They must be relative, use exact filesystem case, remain inside the project
after symlink resolution, and contain no parent traversal, URL, drive-qualified,
or absolute spelling. Binary entries must identify readable UTF-8 `.doria`
files.

Package versions use SemVer, such as `1.4.2` or `2.0.0-rc.1`. Doria toolchain
versions use zero-padded CalVer, such as `2026.03.1-canary`; Baton never compares
or substitutes these domains.

## Build Output

Schema-2 output is target-scoped:

```text
build/<host-target>/<profile>/<target-name>/
├── <target-name>[.exe]  # binary build only
├── build-plan.json
├── saved/               # binary build only
└── build.json           # successful baton build only
```

`saved` holds machine code of your project from earlier builds. The next build
uses it for every function that did not change, so rebuilds finish sooner.
Machine code of Git packages is in the
[dependency cache](dependency-cache.md#compiled-packages), where all your
projects use it. Both are safe to delete at any time.

A library build performs compiler checking and records `"artifact": null`; it
does not invent an archive. Schema 1 retains
`build/<host-target>/<profile>/<package>[.exe]` with its historical receipt.
Failed builds remove stale managed artifacts and receipts. Explicit binary
`--out` paths remain user-directed and receive no managed receipt.

`toolchain.json` is installed-toolchain metadata. `build.json` is a build
receipt. `Baton.lock` separately records the exact dependency graph and is
described in [Lockfile](lockfile.md).
