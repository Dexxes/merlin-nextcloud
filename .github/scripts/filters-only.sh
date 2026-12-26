#!/usr/bin/env bash
# Writes docs_only=true if a pull request or push changes nothing but Markdown
# files. The workflows then skip everything.
#
# Writes filters_only=true if a pull request or push changes content filters or
# the extraction (core/src/Extraction/) and otherwise at most Markdown and test
# harnesses. The workflows then skip everything but the harnesses. In any doubt
# both answers are false (full run).
#
# Writes standalone_only=true if a pull request or push changes the standalone
# server (standalone/ and its own frontend entry points) and otherwise at most
# Markdown. nextcloud.yml then skips the tests in a real Nextcloud; ci.yml runs
# as usual.
#
# Needs a checkout with the history of the compared commits (fetch-depth: 0).
# Usage: filters-only.sh <event name> [<before sha of a push>]
set -uo pipefail

case "$1" in
  pull_request) base='HEAD^1' ;; # HEAD is the merge commit, its first parent the base branch
  push) base="${2:-}" ;;
  *) base='' ;;                  # nightly and manual runs always run everything
esac

docs=false
result=false
standalone=false
if [ -n "$base" ] && files=$(git diff --name-only --no-renames "$base" HEAD); then
  light='^content-filters/|^core/src/Extraction/'
  other=$(grep -vE "$light"'|\.md$|^(core/tests|standalone/tests|nextcloud/tools)/test-[^/]*\.php$' <<<"$files")
  if [ -z "$other" ] && grep -qE "$light" <<<"$files"; then
    result=true
  fi
  if [ -n "$files" ] && ! grep -qvE '\.md$' <<<"$files"; then
    docs=true
  fi
  own='^standalone/|^frontend/src/standalone/|^frontend/src/platform/standalone\.js$|^frontend/vite\.standalone\.config\.mjs$'
  if ! grep -qvE "$own"'|\.md$' <<<"$files" && grep -qE "$own" <<<"$files"; then
    standalone=true
  fi
fi
echo "docs_only=$docs"
echo "filters_only=$result"
echo "standalone_only=$standalone"
