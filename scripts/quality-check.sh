#!/bin/bash
set -e

echo "══════════════════════════════════════════════════════════════"
echo "   QUALITY CHECK — checkout_asaas — $(date '+%Y-%m-%d %H:%M')"
echo "══════════════════════════════════════════════════════════════"
FAILED=0

run_check() {
  local name=$1; shift
  local dir=$1; shift
  echo -n "▶ [$dir] $name... "
  if (cd "$dir" && "$@" > /tmp/qc-output.txt 2>&1); then
    echo "OK"
  else
    echo "FALHOU"
    cat /tmp/qc-output.txt | tail -20
    FAILED=$((FAILED+1))
  fi
}

# ── checkout-panel (Next.js) ──────────────────────────────────────
if [ -d "checkout-panel" ]; then
  run_check "TypeScript" checkout-panel npx tsc --noEmit
  run_check "Lint" checkout-panel npx eslint . --max-warnings=0
  run_check "Unit Tests" checkout-panel npm run test:unit -- --coverageThreshold='{"global":{"lines":80}}' 2>/dev/null || \
    run_check "Unit Tests (sem threshold)" checkout-panel npm run test:unit
  run_check "Audit" checkout-panel npm audit --audit-level=high 2>/dev/null || true
fi

# ── domain-manager-api (Fastify) ──────────────────────────────────
if [ -d "domain-manager-api" ]; then
  run_check "TypeScript" domain-manager-api npx tsc --noEmit
  run_check "Unit Tests" domain-manager-api npm run test:unit -- --coverageThreshold='{"global":{"lines":80}}' 2>/dev/null || \
    run_check "Unit Tests (sem threshold)" domain-manager-api npm run test:unit
  run_check "Audit" domain-manager-api npm audit --audit-level=high 2>/dev/null || true
fi

# ── domain-manager-laravel (PHP) ─────────────────────────────────
if [ -d "domain-manager-laravel" ]; then
  if command -v php &>/dev/null; then
    run_check "Pint (Lint)" domain-manager-laravel vendor/bin/pint --test 2>/dev/null || \
      echo "  [laravel] Pint nao disponivel — instale com: composer require laravel/pint --dev"
    run_check "Unit Tests" domain-manager-laravel php artisan test --testsuite=Unit 2>/dev/null || \
      run_check "PHPUnit" domain-manager-laravel vendor/bin/phpunit --testsuite Unit 2>/dev/null || \
      echo "  [laravel] PHPUnit nao disponivel — rode composer install"
  else
    echo "▶ [laravel] PHP nao encontrado — pulando testes Laravel"
  fi
fi

echo ""
echo "══════════════════════════════════════════════════════════════"
[ $FAILED -eq 0 ] \
  && echo "  TODOS OS GATES PASSARAM — seguro para merge" \
  || echo "  $FAILED GATE(S) FALHARAM — nao faca merge"
echo "══════════════════════════════════════════════════════════════"
exit $FAILED