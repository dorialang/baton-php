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
# The checksums go last: until they arrive, an installer that fetches a new
# archive stops at the mismatch instead of installing it.
gh release upload canary --clobber "$packages"/doria-toolchain-* "$packages"/install.*
gh release upload canary --clobber "$packages/SHA256SUMS"
