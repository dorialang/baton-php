#!/bin/sh

# Runs a Linux toolchain on the oldest processors it supports. A build for the
# processor of the build machine works there and stops with an illegal
# instruction on others.
#
# Usage: check-processors.sh <toolchain-directory>
#
# Needs QEMU's user mode emulators, and a C compiler for an x86-64 toolchain.

set -eu

toolchain=$(CDPATH= cd -- "$1" && pwd)
sandbox=$(mktemp -d)
trap 'rm -rf "$sandbox"' EXIT

case "$toolchain" in
    *-linux-x86_64) emulator=qemu-x86_64 processor=qemu64 ;;
    *-linux-aarch64) emulator=qemu-aarch64 processor=cortex-a53 ;;
    *)
        echo "check-processors: $toolchain is not a Linux toolchain" >&2
        exit 64
        ;;
esac
old() { "$emulator" -cpu "$processor" "$@"; }

cd "$sandbox"
old "$toolchain/libexec/doria/php/bin/php" -n "$toolchain/libexec/doria/baton.phar" --version
old "$toolchain/libexec/doria/php/bin/php" -n "$toolchain/libexec/doria/baton.phar" new hello

# The compiler and the language server use the system's C library, which the
# build machine has only for its own architecture.
if [ "$emulator" = qemu-x86_64 ]; then
    old "$toolchain/bin/doria-lsp" --version
    old "$toolchain/bin/doriac" compile hello/src/main.doria --out debug
    old "$toolchain/bin/doriac" compile hello/src/main.doria --out release --release
    old ./debug
    old ./release
fi
echo "check-processors: $(basename "$toolchain") runs on $processor"
