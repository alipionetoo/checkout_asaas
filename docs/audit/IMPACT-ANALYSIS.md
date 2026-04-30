# Análise de Impacto — checkout_asaas

**Data:** YYYY-MM-DD
**Autor:** [nome]
**PR/Branch:** [link]

## O que está sendo alterado

[Descreva em 2-3 linhas o que muda: qual interface, qual comportamento, qual schema]

## Classificação da mudança

- [ ] **Safe change** — apenas adiciona, não remove nem altera comportamento existente
- [ ] **Breaking change** — remove, renomeia ou altera comportamento de interface pública

Se breaking: qual a estratégia de migração?
- [ ] Versionar a API (v1 → v2)
- [ ] Deprecar com prazo (avisar consumidores, manter v1 por X semanas)
- [ ] Feature flag (rollout gradual)

## Consumidores afetados

| Consumidor | Tipo | Impacto | Ação necessária |
|------------|------|---------|----------------|
| checkout-panel | interno | | |
| domain-manager-api | interno | | |
| domain-manager-laravel | interno | | |
| Asaas Webhook | externo | | |

## Interface antes vs. depois

### Antes
```
[schema, assinatura de função, endpoint, etc.]
```

### Depois
```
[o que muda]
```

## Testes necessários antes do merge

- [ ] Unit test cobrindo o novo comportamento
- [ ] Contract test atualizado para novo schema (se mudou resposta de API)
- [ ] Integration test confirmando que consumidores funcionam com mudança
- [ ] Rollback testado (consigo voltar sem perda de dados?)

## Riscos identificados

| Risco | Probabilidade | Impacto | Mitigação |
|-------|--------------|---------|-----------|
| | | | |

## Aprovação necessária antes de merge

- [ ] Tech lead revisou análise
- [ ] Consumidores notificados (se breaking change)