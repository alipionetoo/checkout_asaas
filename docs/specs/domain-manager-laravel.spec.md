# Spec: Domain Manager Laravel

## Contexto
Painel administrativo Laravel que permite gerenciar tenants, cobranças,
aparência do checkout e integração com Asaas. Consome domain-manager-api.

## Comportamento esperado

### Cenário 1: Login admin
- **Dado que** o admin tem credenciais válidas
- **Quando** faz login via API
- **Então** recebe token Sanctum para operações protegidas

### Cenário 2: Dashboard do tenant
- **Dado que** o admin está autenticado
- **Quando** acessa o dashboard de um tenant
- **Então** vê métricas de cobranças e status da integração

### Cenário 3: Aparência do checkout
- **Dado que** o admin configura cores e logo
- **Quando** salva a aparência
- **Então** o checkout-panel reflete as mudanças

## Critérios de aceite
- [ ] Login/logout funciona com Sanctum
- [ ] CRUD de tenants via painel
- [ ] Sincronização de webhook Asaas
- [ ] Configuração de aparência

## Casos de borda
- O que acontece se a sessão expirar durante operação?
- O que acontece se o Asaas estiver fora do ar ao sincronizar?

## Fora de escopo
- Renderização do checkout (via checkout-panel)
- Lógica de cobrança (via domain-manager-api)