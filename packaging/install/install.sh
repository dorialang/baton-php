#!/bin/sh

# Installs the Doria toolchain (doriac, baton and doria-lsp) for the current
# user on macOS and Linux:
#
#   curl -fsSL https://dorialang.org/install.sh | sh
#
# DORIA_HOME          Where to install. Default: ~/.doria
# DORIA_DOWNLOAD_URL  Where to download from. Default: the canary release
# DORIA_NO_PATH=1     Leave shell startup files unchanged

set -eu

say() { printf '%s\n' "$*"; }
fail() {
    printf 'doria: %s\n' "$*" >&2
    exit 1
}
has() { command -v "$1" >/dev/null 2>&1; }

download() {
    if has curl; then
        curl --fail --location --silent --show-error --retry 3 --output "$2" "$1"
    elif has wget; then
        wget --quiet --output-document="$2" "$1"
    else
        fail 'curl or wget is needed to download the toolchain. Install one of them, then run this installer again.'
    fi
}

sha256() {
    if has sha256sum; then
        sha256sum "$1" | cut -d ' ' -f 1
    elif has shasum; then
        shasum -a 256 "$1" | cut -d ' ' -f 1
    else
        fail 'sha256sum or shasum is needed to verify the download.'
    fi
}

detect_target() {
    system=$(uname -s)
    machine=$(uname -m)
    case "$system" in
        Darwin)
            platform=macos
            # A shell running under Rosetta reports x86_64 on Apple silicon.
            if [ "$(sysctl -n hw.optional.arm64 2>/dev/null || true)" = 1 ]; then
                machine=arm64
            fi
            ;;
        Linux)
            platform=linux
            glibc=$(getconf GNU_LIBC_VERSION 2>/dev/null | cut -d ' ' -f 2 || true)
            [ -n "$glibc" ] || fail 'this Linux system does not use the GNU C library, which the Doria toolchain needs.'
            major=${glibc%%.*}
            minor=${glibc#*.}
            minor=${minor%%.*}
            if [ "$major" -lt 2 ] || { [ "$major" -eq 2 ] && [ "$minor" -lt 36 ]; }; then
                fail "the Doria toolchain needs Ubuntu 24.04, Debian 12 or another Linux system with GNU C library 2.36 or newer; this system has $glibc."
            fi
            ;;
        *) fail "there is no Doria toolchain for $system. On Windows, use the PowerShell installer from https://dorialang.org/download" ;;
    esac
    case "$machine" in
        x86_64 | amd64) architecture=x86_64 ;;
        arm64 | aarch64) architecture=aarch64 ;;
        *) fail "there is no Doria toolchain for $machine processors." ;;
    esac
    target=$platform-$architecture
}

# Adds one line to a shell startup file, once.
add_line() {
    mkdir -p "$(dirname "$1")"
    if [ -f "$1" ] && grep -qxF "$2" "$1"; then
        return
    fi
    printf '\n%s\n' "$2" >> "$1"
    say "Updated $1"
}

configure_path() {
    cat > "$home/env" <<ENV
case ":\$PATH:" in
    *":$home/bin:"*) ;;
    *) export PATH="$home/bin:\$PATH" ;;
esac
ENV
    [ "${DORIA_NO_PATH:-}" != 1 ] || return 0

    line=". \"$home/env\""
    case "$(basename "${SHELL:-sh}")" in
        zsh) add_line "${ZDOTDIR:-$HOME}/.zshrc" "$line" ;;
        bash)
            add_line "$HOME/.bashrc" "$line"
            login=$HOME/.profile
            for file in "$HOME/.bash_login" "$HOME/.bash_profile"; do
                if [ -f "$file" ]; then login=$file; fi
            done
            add_line "$login" "$line"
            ;;
        fish) add_line "${XDG_CONFIG_HOME:-$HOME/.config}/fish/conf.d/doria.fish" "fish_add_path --global --prepend \"$home/bin\"" ;;
        *) add_line "$HOME/.profile" "$line" ;;
    esac
}

report_linker() {
    if [ "$platform" = macos ]; then
        # /usr/bin/cc always exists on macOS and only works with these tools.
        if xcode-select -p >/dev/null 2>&1; then return; fi
        say ''
        say 'Doria links programs with the Xcode Command Line Tools, which are not installed. Install them with:'
        say '  xcode-select --install'
        return
    fi
    if has cc; then return; fi
    say ''
    say 'Doria links programs with a C compiler, which is not installed. Install one with:'
    if has apt-get; then
        say '  sudo apt-get install gcc libc6-dev'
    elif has dnf; then
        say '  sudo dnf install gcc'
    elif has zypper; then
        say '  sudo zypper install gcc'
    elif has pacman; then
        say '  sudo pacman -S gcc'
    else
        say '  your package manager (the package is usually called gcc)'
    fi
}

main() {
    base=${DORIA_DOWNLOAD_URL:-https://github.com/dorialang/baton-php/releases/download/canary}
    home=${DORIA_HOME:-$HOME/.doria}
    home=${home%/}
    case "$home" in
        /*) ;;
        *) fail "DORIA_HOME must be an absolute path: $home" ;;
    esac
    detect_target

    if [ -e "$home" ] && [ ! -f "$home/toolchain.json" ] && [ -n "$(ls -A "$home" 2>/dev/null)" ]; then
        fail "$home already exists and is not a Doria toolchain. Move it, or set DORIA_HOME to another directory."
    fi

    mkdir -p "$(dirname "$home")"
    # Beside the destination, so the finished toolchain moves into place at once.
    stage=$(mktemp -d "$home.install.XXXXXX")
    trap 'rm -rf "$stage"' EXIT
    trap 'exit 130' INT
    trap 'exit 143' TERM

    download "$base/SHA256SUMS" "$stage/SHA256SUMS" || fail "could not download $base/SHA256SUMS"
    entry=$(grep -- "-$target\.tar\.gz\$" "$stage/SHA256SUMS" || true)
    [ -n "$entry" ] || fail "this release has no toolchain for $target."
    expected=${entry%% *}
    archive=${entry##* }

    say "Downloading $archive"
    download "$base/$archive" "$stage/$archive" || fail "could not download $base/$archive"
    [ "$(sha256 "$stage/$archive")" = "$expected" ] ||
        fail 'the download does not match its published checksum. A new build may be going out; run this installer again in a few minutes.'

    mkdir "$stage/toolchain"
    tar -xzf "$stage/$archive" -C "$stage/toolchain" --strip-components=1
    "$stage/toolchain/bin/doriac" --version >/dev/null || fail 'the downloaded compiler does not run on this system.'
    "$stage/toolchain/bin/baton" --version >/dev/null || fail 'the downloaded Baton does not run on this system.'

    if [ -e "$home" ]; then mv "$home" "$stage/previous"; fi
    if ! mv "$stage/toolchain" "$home"; then
        if [ -e "$stage/previous" ]; then mv "$stage/previous" "$home"; fi
        fail "could not install into $home"
    fi

    say "Installed in $home"
    say "  $("$home/bin/doriac" --version)"
    say "  $("$home/bin/baton" --version)"
    configure_path
    report_linker
    say ''
    say 'Open a new terminal, or load Doria into this one:'
    if [ "$(basename "${SHELL:-sh}")" = fish ]; then
        say "  fish_add_path --global --prepend \"$home/bin\""
    else
        say "  . \"$home/env\""
    fi
}

main
