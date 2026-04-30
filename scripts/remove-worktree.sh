#!/bin/bash
set -e

BRANCH=$1
[ -z "$BRANCH" ] && echo "Uso: ./scripts/remove-worktree.sh <branch>" && exit 1

PROJECT_ROOT=$(git rev-parse --show-toplevel)
PROJECT_NAME=$(basename "$PROJECT_ROOT")
WORKTREE_DIR="${PROJECT_ROOT}/../${PROJECT_NAME}-${BRANCH//\//-}"

git worktree remove "$WORKTREE_DIR" --force 2>/dev/null || true
git worktree prune

PROTECTED="main master develop staging production"
IS_PROTECTED=0
for P in $PROTECTED; do
  [ "$BRANCH" = "$P" ] && IS_PROTECTED=1 && break
done

if [ "$IS_PROTECTED" -eq 0 ]; then
  git branch -d "$BRANCH" 2>/dev/null && echo "Branch '$BRANCH' removida." \
    || echo "Branch '$BRANCH' nao removida (tem commits nao mergeados — use -D para forcar)."
else
  echo "Branch '$BRANCH' e protegida — mantida."
fi

echo "Worktree removido e referencias limpas."