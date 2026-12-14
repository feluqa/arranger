#!/usr/bin/env bash
set -euo pipefail

# Publish the next Arranger release. Git tags and Markdown release links are
# updated together so the published tag points at the documentation commit.

if [[ -t 1 && -z "${NO_COLOR:-}" && "${CLICOLOR:-1}" != 0 ]]; then
    RESET=$'\033[0m'; BOLD=$'\033[1m'; DIM=$'\033[2m'
    RED=$'\033[31m'; GREEN=$'\033[32m'; YELLOW=$'\033[33m'
    BLUE=$'\033[34m'; CYAN=$'\033[36m'; MAGENTA=$'\033[35m'
else
    RESET=''; BOLD=''; DIM=''; RED=''; GREEN=''; YELLOW=''
    BLUE=''; CYAN=''; MAGENTA=''
fi

error() { printf '%s%sError:%s %s\n' "$RED" "$BOLD" "$RESET" "$*" >&2; }
info()  { printf '%s[INFO]%s %s\n' "$BLUE" "$RESET" "$*"; }
ok()    { printf '%s[OK]%s   %s\n' "$GREEN" "$RESET" "$*"; }
warn()  { printf '%s[WARN]%s %s\n' "$YELLOW" "$RESET" "$*"; }
die()   { error "$*"; exit 1; }

command -v git >/dev/null 2>&1 || die 'Git is required to publish an Arranger release.'
repo_root=$(git rev-parse --show-toplevel 2>/dev/null) || die 'Run tag.sh inside the Arranger Git repository.'
cd "$repo_root"

remote=${ARRANGER_REMOTE:-origin}
git remote get-url "$remote" >/dev/null 2>&1 || die "Git remote '$remote' does not exist. Set ARRANGER_REMOTE to a valid remote."

if [[ -n "$(git status --porcelain --untracked-files=normal)" ]]; then
    die 'The working tree is not clean. Commit or stash changes before preparing a release.'
fi

branch=$(git branch --show-current)
[[ -n "$branch" ]] || die 'HEAD is detached. Check out the commit you want to release first.'

printf '%s%sARRANGER RELEASE%s\n' "$BOLD" "$MAGENTA" "$RESET"
info "Fetching release tags from $remote..."
git fetch --quiet --tags "$remote" || die "Could not fetch tags from '$remote'."

# Git's version sort is available on both GNU and macOS Git installations.
latest_tag=$(git tag --list --sort=-version:refname \
    | grep -E '^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$' \
    | head -n 1 || true)

first_release=false
reference_tag=''
if [[ -z "$latest_tag" ]]; then
    first_release=true
    reference_tag=$({ grep -hEo 'v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)' README.md docs/*.md 2>/dev/null || true; } | head -n 1 || true)
    suggested_tag=${reference_tag:-v0.1.0}
    info 'No release tags exist yet; this will publish the first release.'
    printf 'Initial version [%s]: ' "$suggested_tag"
    IFS= read -r initial_tag || initial_tag=''
    next_tag=${initial_tag:-$suggested_tag}
    [[ "$next_tag" == v* ]] || next_tag="v$next_tag"
    [[ "$next_tag" =~ ^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]] \
        || die "'$next_tag' is not a valid vMAJOR.MINOR.PATCH release tag."
    reference_tag=$suggested_tag
else
    reference_tag=$latest_tag
    version=${latest_tag#v}
    major=${version%%.*}
    remainder=${version#*.}
    minor=${remainder%%.*}
    patch=${remainder#*.}

    printf '\n%sLatest release%s  %s%s%s\n' "$DIM" "$RESET" "$BOLD" "$latest_tag" "$RESET"
    printf '%sCurrent commit%s  %s (%s)\n' "$DIM" "$RESET" "$(git rev-parse --short HEAD)" "$branch"
    printf '\n%sChoose a version bump%s\n' "$BOLD" "$RESET"
    printf '  %s1%s  patch  %s→ v%s.%s.%s%s\n' "$CYAN" "$RESET" "$DIM" "$major" "$minor" "$((patch + 1))" "$RESET"
    printf '  %s2%s  minor  %s→ v%s.%s.0%s\n' "$CYAN" "$RESET" "$DIM" "$major" "$((minor + 1))" "$RESET"
    printf '  %s3%s  major  %s→ v%s.0.0%s\n' "$CYAN" "$RESET" "$DIM" "$((major + 1))" "$RESET"
    printf 'Patch, minor, or major? [%spatch%s]: ' "$GREEN" "$RESET"
    IFS= read -r bump || bump=''
    bump=${bump:-patch}

    case "$bump" in
        1|patch|PATCH) next_tag="v$major.$minor.$((patch + 1))" ;;
        2|minor|MINOR) next_tag="v$major.$((minor + 1)).0" ;;
        3|major|MAJOR) next_tag="v$((major + 1)).0.0" ;;
        *) die "Unknown version bump '$bump'; choose patch, minor, or major." ;;
    esac
fi

if git show-ref --verify --quiet "refs/tags/$next_tag"; then
    die "Tag $next_tag already exists locally. Fetch tags and choose a different release bump."
fi

doc_files=()
if [[ "$reference_tag" != "$next_tag" ]]; then
    while IFS= read -r -d '' file; do
        if grep -Fq -- "$reference_tag" "$file"; then doc_files+=("$file"); fi
    done < <(git ls-files -z -- '*.md')
fi

update_docs=false
if ((${#doc_files[@]})); then
    printf '\n%sMarkdown references%s\n' "$BOLD" "$RESET"
    for file in "${doc_files[@]}"; do printf '  %s•%s %s\n' "$CYAN" "$RESET" "$file"; done
    printf 'Update %s to %s and commit the documentation changes? [y/N]: ' "$reference_tag" "$next_tag"
    IFS= read -r update_choice || update_choice=''
    case "$update_choice" in y|Y|yes|YES) update_docs=true ;; esac
elif [[ "$reference_tag" == "$next_tag" ]]; then
    info "Markdown release references already use $next_tag."
else
    warn "No tracked Markdown files reference $reference_tag; no documentation commit will be created."
fi

printf '\n'
if [[ "$update_docs" == true ]]; then
    info "Release plan: update Markdown, commit, push $branch, then publish $next_tag."
else
    info "Release plan: publish $next_tag from the current commit."
fi
printf 'Proceed? [y/N]: '
IFS= read -r confirm || confirm=''
case "$confirm" in
    y|Y|yes|YES) ;;
    *) info 'Cancelled; no files, commits, or tags were changed.'; exit 0 ;;
esac

if [[ "$update_docs" == true ]]; then
    temporary_directory=$(mktemp -d "${TMPDIR:-/tmp}/arranger-tag.XXXXXX")
    trap 'rm -rf "$temporary_directory"' EXIT
    escaped_reference=${reference_tag//./\\.}
    index=0
    for file in "${doc_files[@]}"; do
        index=$((index + 1))
        sed "s|$escaped_reference|$next_tag|g" "$file" > "$temporary_directory/$index"
        cat "$temporary_directory/$index" > "$file"
        ok "Updated $file"
    done
    git add -- "${doc_files[@]}"
    git commit -m "docs: prepare $next_tag release"
    info "Pushing release documentation commit to $remote/$branch..."
    git push "$remote" "HEAD:refs/heads/$branch" || die "Documentation commit exists locally but could not be pushed to $remote/$branch."
fi

git tag -a "$next_tag" -m "Arranger $next_tag"
info "Pushing release tag $next_tag to $remote..."
git push "$remote" "refs/tags/$next_tag" || die "Tag $next_tag exists locally but could not be pushed; retry with: git push $remote $next_tag"

ok "Published Arranger $next_tag."
printf '%sTags: https://github.com/feluqa/arranger/tags%s\n' "$DIM" "$RESET"
