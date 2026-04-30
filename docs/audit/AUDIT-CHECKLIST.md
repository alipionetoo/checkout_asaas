# Checklist Pré-Deploy — checkout_asaas

## Pré-requisitos (bloqueia deploy se FALSO)

- [ ] Quality gate passou (`./scripts/quality-check.sh` saiu com 0)
- [ ] Testes de integração passaram contra staging
- [ ] `git status` limpo (sem arquivos não commitados)
- [ ] Branch mergeada em main/develop via PR aprovado
- [ ] Secrets/variáveis de ambiente atualizados na VPS de produção
- [ ] DEPENDENCY-MAP.md revisado — nenhum SPOF novo introduzido

## Banco de dados

- [ ] Migrations testadas em staging antes de produção (Prisma migrate para API)
- [ ] Rollback de migration disponível
- [ ] Backup antes de migration com impacto (`pg_dump` ou snapshot)
- [ ] Queries lentas identificadas (`EXPLAIN ANALYZE`) em staging

## Serviços externos (VPS, APIs)

- [ ] Health check da VPS (157.180.115.54) confirma operacional antes do deploy
- [ ] API Asaas compatível com o código sendo deployado
- [ ] Webhook token do Asaas configurado corretamente

## Observabilidade

- [ ] Logs estruturados implementados nas novas funcionalidades
- [ ] Health check endpoints respondem (API: /health, Laravel: /api/health)
- [ ] Dashboard de monitoramento atualizado se necessário

## Rollback

- [ ] Plano de rollback documentado abaixo
- [ ] Rollback testado em staging (não apenas planejado)

### Plano de rollback para este deploy

```
Versão anterior: [git SHA ou tag]
Comando de rollback: [ex: git revert + systemctl restart]
Impacto do rollback: [dados afetados, usuários impactados]
Responsável pela decisão: [nome]
Tempo estimado de rollback: [minutos]
```

## Aprovação

| Revisor | Papel | Aprovado em |
|---------|-------|-------------|
| | | |