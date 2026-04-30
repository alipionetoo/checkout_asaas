# Spec: Domain Manager API

## Contexto
API Fastify que gerencia tenants, módulos, cobranças e integração Asaas.
Utilizada pelo checkout-panel e pelo domain-manager-laravel.

## Comportamento esperado

### Cenário 1: Criação de tenant
- **Dado que** o admin está autenticado
- **Quando** cria um novo tenant com domínio, nome e publicKey
- **Então** o tenant é salvo no PostgreSQL e retorna com status active

### Cenário 2: Cobrança Asaas
- **Dado que** o tenant tem Asaas API Key configurada
- **Quando** solicita criação de cobrança
- **Então** a cobrança é criada no Asaas e registrada localmente

### Cenário 3: Webhook de pagamento
- **Dado que** o Asaas envia webhook de PAYMENT_RECEIVED
- **Quando** o webhook chega com token válido
- **Então** o status da cobrança é atualizado

## Critérios de aceite
- [ ] CRUD de tenants funciona com autenticação JWT
- [ ] Sincronização de webhook com Asaas funciona
- [ ] Health check responde

## Casos de borda
- O que acontece se a API Key do Asaas for inválida?
- O que acontece se o domínio já existir?

## Fora de escopo
- Frontend de administração (via domain-manager-laravel)