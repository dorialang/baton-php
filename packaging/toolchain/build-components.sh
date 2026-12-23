#!/usr/bin/env bash

# Builds the pinned doriac and doria-lsp components for the host target.
#
# Usage: build-components.sh <llvm-prefix> <output-directory>
#
# <llvm-prefix> comes from build-llvm.sh. On Windows, run this inside a
# configured MSVC developer environment.

set -euo pipefail

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)
pins=$root/packaging/toolchain/components.json
work=${DORIA_TOOLCHAIN_WORK:-$root/build/toolchain-work}
python=$(command -v python3 || command -v python)

pin() {
    "$python" - "$pins" "$@" <<'PY'
import json, sys
value = json.load(open(sys.argv[1], encoding="utf-8"))
for key in sys.argv[2:]:
    value = value[key]
sys.stdout.write(str(value))
PY
}

fail() {
    echo "build-components: $*" >&2
    exit 1
}

checkout_component() {
    local name=$1 directory=$2
    rm -rf "$directory"
    git init --quiet "$directory"
    git -C "$directory" -c core.autocrlf=false fetch --quiet --depth 1 \
        "$(pin components "$name" repository)" "$(pin components "$name" commit)"
    git -C "$directory" -c core.autocrlf=false checkout --quiet --detach FETCH_HEAD
}

[ $# -eq 2 ] || fail 'usage: build-components.sh <llvm-prefix> <output-directory>'
prefix=$(cd "$1" && (pwd -W 2>/dev/null || pwd))
mkdir -p "$work" "$2"
output=$(cd "$2" && pwd)
suffix=''
case "$(uname -s)" in
    MINGW* | MSYS*) suffix=.exe ;;
esac

checkout_component doriac "$work/doria"
checkout_component doria-lsp "$work/doria-language-server"
for name in doria doria-language-server; do
    (cd "$work/$name" && rustup toolchain install --no-self-update)
done
target=$(cd "$work/doria" && rustc -vV | sed -n 's/^host: //p')

(
    cd "$work/doria"
    # build-llvm.sh leaves libffi out, so inkwell must not ask for it.
    LLVM_SYS_181_PREFIX=$prefix \
        DORIA_BUILD_COMMIT=$(pin components doriac commit) \
        cargo build --release --locked --target "$target" \
        --package doriac --bin doriac \
        --features llvm-backend,inkwell/no-libffi-linking
)
(
    cd "$work/doria-language-server"
    # RUSTFLAGS may carry doriac's LLVM link flags, which do not apply here.
    env -u RUSTFLAGS cargo build --release --locked --target "$target" --bin doria-lsp
)

cp "$work/doria/target/$target/release/doriac$suffix" "$output/"
cp "$work/doria-language-server/target/$target/release/doria-lsp$suffix" "$output/"
mkdir -p "$output/LICENSES/doriac" "$output/LICENSES/doria-lsp" "$output/LICENSES/llvm"
cp "$work/doria/LICENSE" "$output/LICENSES/doriac/"
cp "$work/doria-language-server/LICENSE" "$output/LICENSES/doria-lsp/"
cp "$prefix/LICENSE.TXT" "$output/LICENSES/llvm/"

if [ -n "$suffix" ]; then
    # Microsoft's application-local C++ runtime, so both programs start on
    # Windows installations that do not have it yet.
    redist=$(cygpath -u "$VCToolsRedistDir")
    cp "$redist"/x64/Microsoft.VC*.CRT/{msvcp140,vcruntime140,vcruntime140_1}.dll "$output/"
fi

"$output/doriac$suffix" --version --json > "$output/doriac.json"
"$output/doria-lsp$suffix" --version > "$output/doria-lsp.txt"
cat "$output/doriac.json" "$output/doria-lsp.txt"
