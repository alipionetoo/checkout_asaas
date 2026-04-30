#!/bin/bash
set -e

BRANCH=$1
if [ -z "$BRANCH" ]; then
  echo "Uso: ./scripts/new-worktree.sh <nome-do-branch>"
  exit 1
fi

PROJECT_ROOT=$(git rev-parse --show-toplevel)
PROJECT_NAME=$(basename "$PROJECT_ROOT")
WORKTREE_DIR="${PROJECT_ROOT}/../${PROJECT_NAME}-${BRANCH//\//-}"

echo "Criando worktree: $WORKTREE_DIR"
git worktree add "$WORKTREE_DIR" -b "$BRANCH" 2>/dev/null || \
  git worktree add "$WORKTREE_DIR" "$BRANCH"

cd "$WORKTREE_DIR"

# ── BLOCO NODE: checkout-panel ────────────────────────────────────────
if [ -f "checkout-panel/package.json" ]; then
  echo "=== checkout-panel (Next.js) ==="
  (cd checkout-panel && npm install)
fi

# ── BLOCO NODE: domain-manager-api ───────────────────────────────────
if [ -f "domain-manager-api/package.json" ]; then
  echo "=== domain-manager-api (Fastify) ==="
  (cd domain-manager-api && npm install && npx prisma generate)
fi

# ── BLOCO PHP: domain-manager-laravel ────────────────────────────────
if [ -f "domain-manager-laravel/composer.json" ]; then
  echo "=== domain-manager-laravel (Laravel) ==="
  if command -v composer &>/dev/null; then
    (cd domain-manager-laravel && composer install)
  else
    echo "  AVISO: composer nao encontrado — instale dependencias manualmente"
  fi
fi

# ── FIX P2: Env com portas alternadas ────────────────────────────────
PORTA_VARS=(
  "PORT"
  "API_PORT"
  "SERVER_PORT"
  "APP_PORT"
  "REDIS_PORT"
  "POSTGRES_PORT"
  "REDIS_PORT"
)

# .env da raiz (checkout-panel/server.js principal)
if [ -f "$PROJECT_ROOT/.env" ]; then
  cp "$PROJECT_ROOT/.env" .env
  for VAR in "${PORTA_VARS[@]}"; do
    CURRENT=$(grep "^${VAR}=" .env | cut -d'=' -f2)
    if [ -n "$CURRENT" ] && [[ "$CURRENT" =~ ^[0-9]+$ ]]; then
      NEW=$((CURRENT + 1))
      sed -i "s/^${VAR}=${CURRENT}$/${VAR}=${NEW}/" .env
      echo "  [root .env] $VAR: $CURRENT → $NEW"
    fi
  done
fi

# .env do domain-manager-api
if [ -f "$PROJECT_ROOT/domain-manager-api/.env" ]; then
  cp "$PROJECT_ROOT/domain-manager-api/.env" domain-manager-api/.env
  for VAR in "${PORTA_VARS[@]}"; do
    CURRENT=$(grep "^${VAR}=" domain-manager-api/.env | cut -d'=' -f2)
    if [ -n "$CURRENT" ] && [[ "$CURRENT" =~ ^[0-9]+$ ]]; then
      NEW=$((CURRENT + 1))
      sed -i "s/^${VAR}=${CURRENT}$/${VAR}=${NEW}/" domain-manager-api/.env
      echo "  [api .env] $VAR: $CURRENT → $NEW"
    fi
  done
elif [ -f "$PROJECT_ROOT/domain-manager-api/.env.example" ]; then
  cp "$PROJECT_ROOT/domain-manager-api/.env.example" domain-manager-api/.env
  echo "  [api .env] criado do .env.example — preencha variaveis obrigatorias"
fi

# .env do domain-manager-laravel
if [ -f "$PROJECT_ROOT/domain-manager-laravel/.env" ]; then
  cp "$PROJECT_ROOT/domain-manager-laravel/.env" domain-manager-laravel/.env
  for VAR in "${PORTA_VARS[@]}"; do
    CURRENT=$(grep "^${VAR}=" domain-manager-laravel/.env | cut -d'=' -f2)
    if [ -n "$CURRENT" ] && [[ "$CURRENT" =~ ^[0-9]+$ ]]; then
      NEW=$((CURRENT + 1))
      sed -i "s/^${VAR}=${CURRENT}$/${VAR}=${NEW}/" domain-manager-laravel/.env
      echo "  [laravel .env] $VAR: $CURRENT → $NEW"
    fi
  done
elif [ -f "$PROJECT_ROOT/domain-manager-laravel/.env.example" ]; then
  cp "$PROJECT_ROOT/domain-manager-laravel/.env.example" domain-manager-laravel/.env
  echo "  [laravel .env] criado do .env.example — gere APP_KEY com php artisan key:generate"
fi

# ── FIX P3: Customizacoes por projeto ────────────────────────────────
# Isolar dados do Asaas webhook por worktree para nao conflitar
WORKTREE_PREFIX="${BRANCH//\//-}"
if [ -f "domain-manager-api/.env" ]; then
  # Adicionar sufixo ao DATABASE_URL para isolar banco se necessário
  echo "  WORKTREE_PREFIX=$WORKTREE_PREFIX (use para isolar filas/chaves se necessario)"
fi

echo ""
echo "Worktree pronto em: $WORKTREE_DIR"
echo "Proximos passos:"
echo "  cd $WORKTREE_DIR"
echo "  claude"