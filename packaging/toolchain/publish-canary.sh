#!/usr/bin/env bash

# Points the rolling `canary` prerelease at this commit and its packages.
#
# Usage: publish-canary.sh <packages-directory>

set -euo pipefail

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)
packages=$1
commit=$(git -C "$root" rev-parse HEAD)
doriac=$(jq -r .components.doriac.commit "$root/packaging/toolchain/components.json")
language_server=$(jq -r '.components["doria-lsp"].commit' "$root/packaging/toolchain/components.json")

notes=$(mktemp)
trap 'rm -f "$notes"' EXIT
cat > "$notes" <<NOTES
The newest development build of the Doria toolchain: \`doriac\`, \`baton\` and \`doria-lsp\`. It is replaced as Doria develops, and programs may need changes between builds.

macOS and Linux:

\`\`\`sh
curl -fsSL https://github.com/dorialang/baton-php/releases/download/canary/install.sh | sh
\`\`\`

Windows PowerShell:

\`\`\`powershell
irm https://github.com/dorialang/baton-php/releases/download/canary/install.ps1 | iex
\`\`\`

Run \`baton doctor\` to check the installation.

| Component | Source |
| --- | --- |
| doriac | dorialang/doria@$doriac |
| doria-lsp | dorialang/doria-language-server@$language_server |
| baton | dorialang/baton-php@$commit |
NOTES

git -C "$root" push --force origin "$commit:refs/tags/canary"
title="Doria canary ($(date -u +%Y-%m-%d))"
if gh release view canary >/dev/null 2>&1; then
    gh release edit canary --prerelease --latest=false --title "$title" --notes-file "$notes"
else
    gh release create canary --verify-tag --prerelease --latest=false --title "$title" --notes-file "$notes"
fi
# Runs a command again when GitHub answers with an error.
retry() {
    local pause
    for pause in 5 20 60; do
        "$@" && return
        echo "Trying again in $pause seconds: $*" >&2
        sleep "$pause"
    done
    "$@"
}

asset_id() {
    gh api "repos/{owner}/{repo}/releases/tags/canary" \
        --jq ".assets[] | select(.name == \"$1\") | .id"
}

# Puts an uploaded file in the place of the published one. A repeated call
# continues where the last one stopped.
replace() {
    local name=$1 old new
    new=$(asset_id "next-$name") || return
    [ -n "$new" ] || return 0
    old=$(asset_id "$name") || return
    if [ -n "$old" ]; then
        gh api --method DELETE "repos/{owner}/{repo}/releases/assets/$old" || return
    fi
    gh api --method PATCH "repos/{owner}/{repo}/releases/assets/$new" -f name="$name" --silent
}

# Every file arrives under another name first, so that a failed upload leaves
# the published files as they are.
staged=$(mktemp -d)
trap 'rm -rf "$notes" "$staged"' EXIT
for file in "$packages"/doria-toolchain-* "$packages"/install.* "$packages/SHA256SUMS"; do
    ln -s "$(realpath "$file")" "$staged/next-$(basename "$file")"
done
retry gh release upload canary --clobber "$staged"/next-*

# The checksums go last: until they arrive, an installer that fetches a new
# archive stops at the mismatch instead of installing it.
for file in "$packages"/doria-toolchain-* "$packages"/install.* "$packages/SHA256SUMS"; do
    retry replace "$(basename "$file")"
done
