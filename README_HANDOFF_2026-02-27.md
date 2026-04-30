# Handoff OmniForge Checkout - 27/02/2026

## 1) Objetivo deste arquivo
Retomar rapidamente amanha exatamente do ponto atual, sem perder contexto tecnico/operacional.

## 2) Estado atual (resumo executivo)
- Ambiente de producao online em `checkout.omniforge.com.br`.
- Fluxo de checkout funcionando com OmniForge + Asaas.
- `RECURRING` retorna `checkoutUrl` e esta restrito a `CREDIT_CARD`.
- `BOLETO` bloqueado globalmente no hub.
- Fuso horario do painel corrigido para Brasil (`America/Sao_Paulo`).
- Aba `Integracoes` no painel mostra instrucoes sempre (antes e depois de gerar kit).

## 3) Infra e acesso operacional
- VPS: `5.78.177.183`
- SSH porta: `60022`
- Usuario operacional: `omniroot`
- Servicos importantes:
  - `php8.4-fpm`
  - `checkout-panel.service`

## 4) Regras de pagamento ativas no sistema

### 4.1 Regra global
- Metodos permitidos no hub: `PIX`, `CREDIT_CARD`
- `BOLETO` e qualquer outro metodo: bloqueado com erro explicito.

### 4.2 Regra por tipo de servico
- `ONE_TIME`: `PIX` e/ou `CREDIT_CARD`
- `RECURRING`: apenas `CREDIT_CARD` (PIX bloqueado automaticamente)

## 5) Endpoints principais
- Criacao de sessao:
  - `POST /api/v1/checkout/session`
  - Compatibilidade tambem ativa em `/api/checkout/session`
- Webhook Asaas:
  - `POST /api/asaas/webhook`

## 6) Contrato obrigatorio de autenticacao (backend tenant -> OmniForge)
- `X-Tenant`
- `X-Timestamp` (`unix_seconds`)
- `X-Signature = HMAC_SHA256(tenantSecret, timestamp + "." + rawBody)`
- `Idempotency-Key`

## 7) Contrato de payload (checkout/session)
- Obrigatorio:
  - `externalReference`
  - `customer` completo
  - e (`serviceId`) ou (`amount + description`)
- `customer` minimo:
  - `name`, `email`, `cpfCnpj`, `phone`, `address`, `addressNumber`, `postalCode`, `province`, `city`
- Normalizacao obrigatoria:
  - `cpfCnpj`, `phone`, `postalCode` somente digitos

## 8) Correcoes aplicadas nesta rodada

### 8.1 Integracoes no painel
- Fluxo em 3 etapas mantido:
  1. Cadastro de Tenant
  2. Servicos
  3. Integracoes
- Aba `Integracoes` agora tem:
  - kit base sempre visivel
  - kit real apos selecionar tenant+servico e clicar `Gerar kit`
  - blocos copiaveis: variaveis, script, instrucoes, prompt para outro Codex

### 8.2 Recorrencia sem URL (resolvido)
- Problema: sessao `RECURRING` ativa sem `checkoutUrl`.
- Correcao:
  - fluxo recorrente prioriza checkout recorrente com URL
  - fallback com assinatura e tentativa de resolver URL
  - erro explicito se nao houver URL (`recurring_checkout_url_unavailable`)

### 8.3 Boleto bloqueado (resolvido)
- Bloqueio hard no backend:
  - se `paymentMethods` tiver item fora de `PIX`/`CREDIT_CARD`, retorna `422 invalid_payment_methods`
  - hint explicito informando que boleto nao e suportado

### 8.4 Fuso horario Brasil (resolvido)
- Datas no dashboard/cobrancas/tenants/users formatadas com `America/Sao_Paulo`.

## 9) Arquivos principais alterados em producao
- Backend Laravel:
  - `/home/omniroot/domain-manager-laravel/app/Http/Controllers/CheckoutController.php`
  - `/home/omniroot/domain-manager-laravel/app/Http/Controllers/AdminTenantController.php`
- Frontend Next:
  - `/home/omniroot/checkout-panel/src/app/dashboard/tenants/tenants-client.tsx`
  - `/home/omniroot/checkout-panel/src/app/dashboard/cobrancas/charges-client.tsx`
  - `/home/omniroot/checkout-panel/src/app/dashboard/page.tsx`
  - `/home/omniroot/checkout-panel/src/app/dashboard/tenants/[id]/page.tsx`
  - `/home/omniroot/checkout-panel/src/app/dashboard/users/page.tsx`

## 10) Backup feito antes de encerrar
- Backup desta rodada:
  - `/home/omniroot/backups/omniforge-20260227-003331`

## 11) Checklist de retomada para amanha
1. Abrir `checkout.omniforge.com.br/dashboard/tenants` e validar aba `Integracoes`.
2. Gerar kit para um servico `ONE_TIME` e um `RECURRING`.
3. Testar `RECURRING` e confirmar retorno com:
   - `kind: RECURRING`
   - `paymentMethods: ["CREDIT_CARD"]`
   - `checkoutUrl` preenchida.
4. Testar tentativa com `paymentMethods: ["BOLETO"]` e confirmar:
   - `422 invalid_payment_methods`.
5. Validar uma cobranca no painel `Cobrancas` e conferir horario em UTC-3.
6. Validar webhook de pagamento atualizando status no painel.

## 12) Pendencias recomendadas
- Rotacionar segredos que ja apareceram em conversa/log.
- Definir rotina de reconcilicao diaria de pagamentos (job).
- Criar monitoramento automatico por tenant (falhas webhook, taxa erro, latencia).

## 13) Comandos operacionais uteis
- Reiniciar backend PHP:
  - `sudo systemctl restart php8.4-fpm`
- Ver status backend:
  - `sudo systemctl is-active php8.4-fpm`
- Reiniciar painel:
  - `sudo systemctl restart checkout-panel.service`
- Ver status painel:
  - `sudo systemctl is-active checkout-panel.service`

---
Se este arquivo for atualizado, manter sempre data no nome e adicionar novo backup da rodada.
