#!/bin/sh

# Installs a packaged toolchain the way a user does and exercises it.
#
# Usage: smoke.sh <directory-with-archives-and-SHA256SUMS>
#
# On Linux, run it in a disposable container: it installs a C compiler if none
# is present.

set -eu

root=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
packages=$(CDPATH= cd -- "$1" && pwd)
sandbox=$(mktemp -d)
trap 'rm -rf "$sandbox"' EXIT

fail() {
    echo "smoke: $*" >&2
    exit 1
}

# A home directory with a space and a non-ASCII letter, and an unrelated
# doriac earlier on PATH that must never be selected.
home="$sandbox/home Ω"
mkdir -p "$home" "$sandbox/decoy"
printf '#!/bin/sh\necho "the wrong doriac ran" >&2\nexit 99\n' > "$sandbox/decoy/doriac"
chmod +x "$sandbox/decoy/doriac"

clean() {
    env -i HOME="$home" SHELL=/bin/sh LANG=C.UTF-8 TMPDIR="${TMPDIR:-/tmp}" \
        PATH="$sandbox/decoy:/usr/bin:/bin:/usr/sbin:/sbin" \
        DORIA_DOWNLOAD_URL="file://$packages" "$@"
}
# Runs a command line in a new login shell, as a new terminal would.
terminal() { clean sh -lc "cd \"$sandbox\" && $1"; }

had_compiler=yes
command -v cc >/dev/null 2>&1 || had_compiler=no

clean sh "$root/packaging/install/install.sh" | tee "$sandbox/install.log"
if [ "$had_compiler" = no ]; then
    grep -q 'links programs with a C compiler' "$sandbox/install.log" ||
        fail 'the installer did not report the missing C compiler'
    if command -v apt-get >/dev/null 2>&1; then
        apt-get install --yes --no-install-recommends gcc libc6-dev >/dev/null
    else
        dnf install --assumeyes --quiet gcc >/dev/null
    fi
fi

terminal 'doriac --version && baton --version && doria-lsp --version'
[ "$(terminal 'command -v doriac')" = "$home/.doria/bin/doriac" ] ||
    fail 'a new terminal does not find the installed doriac first'
terminal 'baton doctor'
terminal 'baton new hello-doria && cd hello-doria && baton check'
terminal 'cd hello-doria && baton run' | tee "$sandbox/run.log"
grep -q 'Hello' "$sandbox/run.log" || fail 'baton run did not run the new project'
terminal 'cd hello-doria && baton build --release && baton run --release'

# Installing again replaces the toolchain and leaves one startup line.
clean sh "$root/packaging/install/install.sh" >/dev/null
[ "$(grep -c '\.doria/env' "$home/.profile")" = 1 ] || fail 'the startup line was added twice'
[ -z "$(find "$home" -maxdepth 1 -name '.doria.install.*')" ] || fail 'the installer left its staging directory'

# The toolchain works from wherever it is moved.
mv "$home/.doria" "$sandbox/moved toolchain"
clean "$sandbox/moved toolchain/bin/baton" doctor

# A directory that is not a toolchain is never replaced.
mkdir "$home/.doria"
echo keep > "$home/.doria/notes"
if clean sh "$root/packaging/install/install.sh" >/dev/null 2>&1; then
    fail 'the installer replaced a directory it does not own'
fi
[ "$(cat "$home/.doria/notes")" = keep ] || fail 'the installer changed a directory it does not own'
echo 'smoke: passed'
