#!/usr/bin/env bash
# Release gate: create an annotated git tag on HEAD only when both the
# PHP 8.5 and PHP 8.6 results are exactly "pass". Never pushes the tag.
set -euo pipefail

usage() {
    cat >&2 <<'EOF'
Usage: scripts/release-tag.sh <php85-result> <php86-result> <tag-name>

Creates the annotated tag <tag-name> on HEAD only when both results are
exactly "pass". Any other value is treated as failure (non-zero exit, no tag).
The tag is NOT pushed.

Example: scripts/release-tag.sh pass pass 4.0
EOF
}

fail() {
    echo "release-tag: $1" >&2
    exit 1
}

if [ "$#" -ne 3 ]; then
    usage
    exit 2
fi

php85_result=$1
php86_result=$2
tag_name=$3

[ -n "$tag_name" ] || fail "tag name must not be empty"

[ "$php85_result" = "pass" ] || fail "PHP 8.5 result is '$php85_result', not 'pass'; no tag created"
[ "$php86_result" = "pass" ] || fail "PHP 8.6 result is '$php86_result', not 'pass'; no tag created"

git check-ref-format "refs/tags/$tag_name" || fail "invalid tag name '$tag_name'"

if git rev-parse -q --verify "refs/tags/$tag_name" >/dev/null; then
    fail "tag '$tag_name' already exists; no tag created"
fi

if ! git diff --quiet HEAD --; then
    fail "working tree has uncommitted tracked changes; no tag created"
fi

git tag -a "$tag_name" -m "Release $tag_name"
echo "Created tag '$tag_name' on $(git rev-parse --short HEAD). Not pushed."
