# Dependency Cache

Git dependencies use one user-scoped, content-addressed cache. Doria projects do
not receive a `vendor/` directory.

| Platform | Default root |
| --- | --- |
| Linux | `$XDG_CACHE_HOME/doria/baton`, otherwise `$HOME/.cache/doria/baton` |
| macOS | `$HOME/Library/Caches/Doria/Baton` |
| Windows | `%LOCALAPPDATA%\Doria\Baton\Cache` |

Mirrors are keyed by canonical Git URL. Immutable checkouts are keyed by URL and
exact commit, carry an integrity marker, and are reused without network access.
Publication and concurrent writers are lock-protected and atomic. Incomplete or
corrupt entries fail offline; online operation may rebuild them from Git.

Git runs without interactive prompts, user/system configuration, hooks, smudge
filters, or submodules. Cache paths are derived from hashes rather than package
or selector text, and symlink boundaries cannot redirect cache writes.

Path dependencies stay at their declared live locations and never enter this
cache. Normal, development, and processor Git sources share the same exact
cache rules. Baton adds no project-local package store, and no command that
removes mirrors or checkouts.

## Compiled packages

The `compiled` folder in the cache holds machine code of Git packages. The
first project that builds with a package saves it there, and your other projects
use it in their builds. Machine code that no build used for 14 days is removed
automatically. You can delete the folder at any time; the next build writes it
again.

Packages at a path are compiled with the project that uses them, and their
machine code stays in the `build` folder of that project.

Processor response state is separate private build state under
`build/.baton/processors`; it is keyed by exact protocol, compiler, graph,
source, binary, filter, and request facts rather than by timestamps.
