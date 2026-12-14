#!/bin/sh
set -eu

# Publish the next semantic release tag from the current commit.
# Use ARRANGER_REMOTE to choose a remote other than origin.

fail() {
    printf 'Error: %s\n' "$1" >&2
    exit 1
}

command -v git >/dev/null 2>&1 || fail 'Git is required to publish an Arranger release.'
git rev-parse --show-toplevel >/dev/null 2>&1 || fail 'run tag.sh from inside the Arranger Git repository.'

remote=${ARRANGER_REMOTE:-origin}
git remote get-url "$remote" >/dev/null 2>&1 || fail "Git remote '$remote' does not exist. Set ARRANGER_REMOTE to a valid remote."

if [ -n "$(git status --porcelain --untracked-files=normal)" ]; then
    fail 'the working tree is not clean; commit or stash changes before tagging a release.'
fi

branch=$(git branch --show-current)
[ -n "$branch" ] || fail 'HEAD is detached; check out the commit you want to release first.'

printf 'Fetching release tags from %s...\n' "$remote"
git fetch --quiet --tags "$remote" || fail "could not fetch tags from '$remote'."

# Git's version sort keeps this portable across Linux and macOS.
latest_tag=$(git tag --list --sort=-version:refname \
    | grep -E '^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$' \
    | head -n 1 || true)
[ -n "$latest_tag" ] || fail 'no vMAJOR.MINOR.PATCH release tag exists; create the first release tag manually.'

version=${latest_tag#v}
major=${version%%.*}
remainder=${version#*.}
minor=${remainder%%.*}
patch=${remainder#*.}

printf '\nLatest release: %s\n' "$latest_tag"
printf 'Current commit: %s (%s)\n' "$(git rev-parse --short HEAD)" "$branch"
printf '\nChoose the release bump:\n'
printf '  1) patch  (%s.%s.%s)\n' "$major" "$minor" "$((patch + 1))"
printf '  2) minor  (%s.%s.0)\n' "$major" "$((minor + 1))"
printf '  3) major  (%s.0.0)\n' "$((major + 1))"
printf 'Patch, minor, or major? [patch/minor/major]: '
IFS= read -r bump || fail 'no version choice was entered.'

case "$bump" in
    1|patch|PATCH)
        next_version="$major.$minor.$((patch + 1))"
        ;;
    2|minor|MINOR)
        next_version="$major.$((minor + 1)).0"
        ;;
    3|major|MAJOR)
        next_version="$((major + 1)).0.0"
        ;;
    *)
        fail "unknown version bump '$bump'; choose patch, minor, or major."
        ;;
esac

next_tag="v$next_version"
if git show-ref --verify --quiet "refs/tags/$next_tag"; then
    fail "tag $next_tag already exists locally; fetch tags and choose again."
fi

printf '\nCreate and publish %s from %s to %s? [y/N]: ' "$next_tag" "$(git rev-parse --short HEAD)" "$remote"
IFS= read -r confirm || confirm=''
case "$confirm" in
    y|Y|yes|YES)
        ;;
    *)
        printf 'Cancelled; no tag was created.\n'
        exit 0
        ;;
esac

git tag -a "$next_tag" -m "Arranger $next_tag"
if ! git push "$remote" "refs/tags/$next_tag"; then
    fail "tag $next_tag exists locally, but publishing to '$remote' failed; check the remote, then retry with: git push $remote $next_tag"
fi

printf 'Published %s to %s.\n' "$next_tag" "$remote"
