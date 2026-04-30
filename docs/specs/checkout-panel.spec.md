# Spec: Checkout Panel

## Contexto
Painel de checkout que os tenants embutem em seus sites. O administrador configura
módulos e aparência via domain-manager-api. O painel renderiza o checkout para o
cliente final com integração Asaas.

## Comportamento esperado

### Cenário 1: Renderização do checkout
- **Dado que** o tenant tem domínio configurado e módulos ativos
- **Quando** o cliente final acessa o checkout
- **Então** o painel renderiza os módulos na ordem configurada

### Cenário 2: Webhook de pagamento
- **Dado que** o cliente completa o pagamento no Asaas
- **Quando** o webhook de payment_received chega
- **Então** o status da cobrança é atualizado para RECEIVED

## Critérios de aceite
- [ ] Checkout renderiza módulos do tenant corretamente
- [ ] Webhook de pagamento atualiza status
- [ ] URLs de sucesso/cancelamento/expirado redirecionam

## Casos de borda
- O que acontece se o tenant não tiver Asaas API Key configurada?
- O que acontece se o webhook chegar com token inválido?

## Fora de escopo
- Gestão de tenants (via domain-manager-api)
- Configuração de domínios (via domain-manager-laravel)