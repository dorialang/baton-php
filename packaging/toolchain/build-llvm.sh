#!/usr/bin/env bash

# Builds the pinned LLVM that doriac links.
#
# Usage: build-llvm.sh <prefix>
#
# LLVM is built without optional system libraries and without a shared library,
# so llvm-sys links it into doriac statically and the finished compiler needs no
# LLVM installation. On Windows, run this inside a configured MSVC developer
# environment.

set -euo pipefail

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)
pins=$root/packaging/toolchain/llvm.json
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
    echo "build-llvm: $*" >&2
    exit 1
}

sha256() {
    "$python" - "$1" <<'PY'
import hashlib, sys
digest = hashlib.sha256()
with open(sys.argv[1], "rb") as file:
    for block in iter(lambda: file.read(1 << 20), b""):
        digest.update(block)
sys.stdout.write(digest.hexdigest())
PY
}

fetch_source() {
    local name=$1 destination=$2 url expected archive
    url=$(pin sources "$name" url)
    expected=$(pin sources "$name" sha256)
    archive=$work/${url##*/}
    curl --fail --location --silent --show-error --retry 5 --retry-connrefused \
        --output "$archive" "$url"
    [ "$(sha256 "$archive")" = "$expected" ] || fail "checksum mismatch for $url"
    (cd "$work" && cmake -E tar xf "$archive")
    rm -rf "$destination"
    mv "$work/$(basename "$archive" .tar.xz)" "$destination"
    rm "$archive"
}

[ $# -eq 1 ] || fail 'usage: build-llvm.sh <prefix>'
mkdir -p "$work" "$1"
prefix=$(cd "$1" && (pwd -W 2>/dev/null || pwd))
options=()
# LLVM looks for its shared CMake modules in a sibling `cmake` directory.
fetch_source llvm "$work/llvm"
fetch_source cmake "$work/cmake"

case "$(uname -s)" in
    MINGW* | MSYS*)
        options+=(-DCMAKE_C_COMPILER=cl -DCMAKE_CXX_COMPILER=cl -DLLVM_ENABLE_DIA_SDK=OFF)
        ;;
    Linux)
        # GCC 15 no longer supplies the fixed-width integers LLVM 18 uses
        # without including.
        options+=('-DCMAKE_CXX_FLAGS=-include cstdint')
        ;;
esac

cmake -S "$work/llvm" -B "$work/llvm-build" -G Ninja \
    -DCMAKE_BUILD_TYPE=Release \
    -DCMAKE_INSTALL_PREFIX="$prefix" \
    -DBUILD_SHARED_LIBS=OFF \
    -DLLVM_BUILD_LLVM_DYLIB=OFF \
    -DLLVM_ENABLE_ASSERTIONS=OFF \
    -DLLVM_ENABLE_BINDINGS=OFF \
    -DLLVM_ENABLE_CURL=OFF \
    -DLLVM_ENABLE_FFI=OFF \
    -DLLVM_ENABLE_HTTPLIB=OFF \
    -DLLVM_ENABLE_LIBEDIT=OFF \
    -DLLVM_ENABLE_LIBXML2=OFF \
    -DLLVM_ENABLE_TERMINFO=OFF \
    -DLLVM_ENABLE_ZLIB=OFF \
    -DLLVM_ENABLE_ZSTD=OFF \
    -DLLVM_INCLUDE_BENCHMARKS=OFF \
    -DLLVM_INCLUDE_DOCS=OFF \
    -DLLVM_INCLUDE_EXAMPLES=OFF \
    -DLLVM_INCLUDE_TESTS=OFF \
    '-DLLVM_DISTRIBUTION_COMPONENTS=llvm-config;llvm-headers;llvm-libraries' \
    ${options[@]+"${options[@]}"}
cmake --build "$work/llvm-build" --target install-distribution
cp "$work/llvm/LICENSE.TXT" "$prefix/LICENSE.TXT"

if [ "$(uname -s)" = Linux ]; then
    # llvm-sys searches this directory first and asks for libstdc++. With
    # only the static archive here, the compiler does not depend on the C++
    # runtime of the machine it is installed on.
    cp "$(c++ -print-file-name=libstdc++.a)" "$prefix/lib/libstdc++.a"
fi
rm -rf "$work/llvm-build" "$work/llvm" "$work/cmake"
