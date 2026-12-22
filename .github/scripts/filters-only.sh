#!/usr/bin/env bash
# Writes filters_only=true if a pull request or push changes content filters and
# otherwise at most Markdown and test harnesses. The workflows then skip
# everything but the harnesses. In any doubt the answer is false (full run).
#
# Needs a checkout with the history of the compared commits (fetch-depth: 0).
# Usage: filters-only.sh <event name> [<before sha of a push>]
set -uo pipefail

case "$1" in
  pull_request) base='HEAD^1' ;; # HEAD is the merge commit, its first parent the base branch
  push) base="${2:-}" ;;
  *) base='' ;;                  # nightly and manual runs always run everything
esac

result=false
if [ -n "$base" ] && files=$(git diff --name-only --no-renames "$base" HEAD); then
  other=$(grep -vE '^content-filters/|\.md$|^(core/tests|standalone/tests|nextcloud/tools)/test-[^/]*\.php$' <<<"$files")
  if [ -z "$other" ] && grep -q '^content-filters/' <<<"$files"; then
    result=true
  fi
fi
echo "filters_only=$result"
