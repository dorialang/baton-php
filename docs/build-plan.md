# Compiler Build Plans

For schema 2, Baton converts the selected package target and deterministic source
inventory into compiler build-plan schema 2. `doriac` does not read
`Baton.toml`, discover files, or resolve packages.

Plans contain the edition, compiler package identity, selected target, active
scopes, canonical machine-local package root, normalized namespace mappings,
stable source identities, exact normal/development dependency edges, and compiler profile.
Every reachable package has its own root, namespace mappings, main source
inventory, generated sources, and direct edges. Dependency binary sources and
dependency-owned development sources are never activated implicitly. Test plans
activate the selected package's development graph; ordinary plans do not. Local manifest names use the
synthetic `local/<name>` compiler identity. Source identities use
`<compiler-package>:<package-relative-path>`. Package roots are canonical
machine-local inputs; source identities and paths remain package-relative.

Every package carries `unsafePolicy`, `"allow"` or `"deny"`, from the `unsafe`
setting of its `Baton.toml`. The compiler enforces it. A binary target carries
`windowsSubsystem`, `"console"` or `"gui"`.

Plans written by `build`, `run`, and `test` carry `nativeLibraries` on each
package that declares libraries for the current system:

```json
"nativeLibraries": [
  {
    "name": "zlib",
    "link": "dynamic",
    "inputs": [
      { "kind": "searchPath", "path": "native/windows/lib" },
      { "kind": "library", "name": "zlib" }
    ],
    "runtimeFiles": ["native/windows/bin/zlib1.dll"]
  }
]
```

An input is a `library`, `searchPath`, `framework`, or `file`. Project paths are
package-relative; paths from pkg-config are absolute. The compiler links the
libraries the program calls and places their runtime files beside it. Plans that
produce no program, for `check`, processor metadata, and tooling, carry no link
inputs.

Baton writes deterministic pretty JSON with fixed field order, binary-sorted
mappings and sources, and a trailing newline. It writes through a complete
same-directory temporary file and records SHA-256 over the exact final bytes.

Schema-2 commands use:

```text
doriac check --build-plan <managed-plan>
doriac compile --build-plan <managed-plan> --out <artifact>
```

Standalone plans live at
`build/<host-target>/<profile>/<target-name>/build-plan.json`; workspace plans
insert `<compiler-package>/` before the target. Test and tooling plans use the
same schema, with one generated dispatcher entry or no runtime entry respectively. `check` writes no
receipt. A successful managed `build` writes versioned `build.json` containing
manifest and compiler identities, target, profile, exact compiler commit, plan
hash, exact lock identity, deterministic live path-dependency content facts, and
binary hash or `artifact: null` for a library. Where applicable, receipts add
workspace-lock identity plus generated-source and processor provenance.

A package with native libraries adds `nativeLibraries` to the receipt. Each
record names the owning `compilerPackage`, the library, its link mode, its
resolved inputs, and its runtime files. A library found through pkg-config also
records `pkgConfig`: the pkg-config package, its version, and the exact `--libs`
output.

```json
"nativeLibraries": [
  {
    "compilerPackage": "acme/zlib",
    "name": "zlib",
    "link": "dynamic",
    "inputs": [{ "kind": "library", "name": "z" }],
    "runtimeFiles": [],
    "pkgConfig": { "package": "zlib", "version": "1.3", "libs": "-lz\n" }
  }
]
```

Receipts contain only relative managed paths and no project, compiler, runtime,
cache, or environment paths. The one exception is a system library folder or
file that pkg-config reports, which is recorded as pkg-config printed it.

Schema 1 deliberately retains direct entry-file invocation and its historical
layout. This separation is compatibility behavior, not an internal shortcut.
