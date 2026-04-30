"use client"

import Link from "next/link"
import { useEffect, useMemo, useState } from "react"

import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"

type Service = {
  id: number
  tenant_id: number
  name: string
  description?: string
  amount: string
  charge_kind: "ONE_TIME" | "RECURRING"
  recurring_cycle?: "MONTHLY" | "YEARLY"
}

type Tenant = {
  id: number
  domain: string
  name: string
  description?: string
  status: string
  publicKey: string
  hasOwnAsaasKey?: boolean
  asaasWebhook?: {
    url?: string | null
    status?: string | null
    lastTestAt?: string | null
    hasWebhook?: boolean
  }
  monitor: {
    health: "ATIVO" | "DEGRADADO" | "INATIVO"
    lastActivityAt?: string | null
    failed24h: number
    success24h: number
  }
  indicators: {
    revenueTotal: number
    revenue30d: number
    salesTotal: number
    sales30d: number
    avgTicket: number
  }
  services: Service[]
}

type IntegrationKit = {
  tenant: { id: number; domain: string; name: string; publicKey: string }
  service: { id: number; name: string; chargeKind: string; recurringCycle?: string | null }
  tenantSecret: string
  apiBase: string
  snippet: string
  envBlock: string
  instructions: string
  codexPrompt?: string
}

function brl(value: number): string {
  return new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" }).format(value)
}

function healthClass(health?: string): string {
  if (health === "ATIVO") return "text-emerald-400"
  if (health === "DEGRADADO") return "text-amber-400"
  return "text-zinc-400"
}

function extractErrorMessage(payload: unknown, fallback: string): string {
  if (!payload || typeof payload !== "object") return fallback

  const record = payload as Record<string, unknown>
  const details = record.details
  if (typeof details === "string" && details.trim()) return details

  const message = record.message
  if (typeof message === "string" && message.trim()) return message

  const errors = record.errors
  if (errors && typeof errors === "object") {
    const firstGroup = Object.values(errors as Record<string, unknown[]>)[0]
    if (Array.isArray(firstGroup) && typeof firstGroup[0] === "string") {
      return firstGroup[0]
    }
  }

  const error = record.error
  if (typeof error === "string" && error.trim()) return error

  return fallback
}

export function TenantsClient({ canEdit }: { canEdit: boolean }) {
  const [tab, setTab] = useState<"tenants" | "services" | "integrations">("tenants")
  const [tenants, setTenants] = useState<Tenant[]>([])
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [createdSecret, setCreatedSecret] = useState("")

  const [domain, setDomain] = useState("")
  const [name, setName] = useState("")
  const [tenantDescription, setTenantDescription] = useState("")
  const [createAsaasApiKey, setCreateAsaasApiKey] = useState("")

  const [serviceTenantId, setServiceTenantId] = useState("")
  const [serviceName, setServiceName] = useState("")
  const [serviceDesc, setServiceDesc] = useState("")
  const [serviceAmount, setServiceAmount] = useState("")
  const [chargeKind, setChargeKind] = useState<"ONE_TIME" | "RECURRING">("ONE_TIME")
  const [cycle, setCycle] = useState<"MONTHLY" | "YEARLY">("MONTHLY")

  const [integrationTenantId, setIntegrationTenantId] = useState("")
  const [integrationServiceId, setIntegrationServiceId] = useState("")
  const [kitLoading, setKitLoading] = useState(false)
  const [kit, setKit] = useState<IntegrationKit | null>(null)
  const [integrationAsaasApiKey, setIntegrationAsaasApiKey] = useState("")
  const [integrationWebhookUrl, setIntegrationWebhookUrl] = useState("")
  const [integrationWebhookStatus, setIntegrationWebhookStatus] = useState<string | null>(null)
  const [integrationWebhookLastTestAt, setIntegrationWebhookLastTestAt] = useState<string | null>(null)
  const [webhookLoading, setWebhookLoading] = useState(false)

  const integrationTenant = useMemo(
    () => tenants.find((t) => String(t.id) === integrationTenantId) || null,
    [tenants, integrationTenantId]
  )

  const flatServices = useMemo(
    () => tenants.flatMap((t) => t.services.map((s) => ({ ...s, tenantDomain: t.domain }))),
    [tenants]
  )

  const servicesForIntegration = useMemo(
    () => flatServices.filter((s) => integrationTenantId && String(s.tenant_id) === integrationTenantId),
    [flatServices, integrationTenantId]
  )

  const selectedIntegrationService = useMemo(
    () => flatServices.find((s) => String(s.id) === integrationServiceId) || null,
    [flatServices, integrationServiceId]
  )

  const integrationTenantDomain = kit?.tenant.domain || integrationTenant?.domain || "<tenant-domain>"
  const integrationPublicKey = kit?.tenant.publicKey || integrationTenant?.publicKey || "<tenant-public-key>"
  const integrationServiceValue = String(kit?.service.id || selectedIntegrationService?.id || "<service-id>")
  const integrationApiBase = kit?.apiBase || "https://checkout.omniforge.com.br/api"
  const integrationChargeKind = kit?.service.chargeKind || selectedIntegrationService?.charge_kind || "ONE_TIME"
  const integrationRecurringOnlyCard = integrationChargeKind === "RECURRING"
  const integrationSamplePaymentMethods = integrationRecurringOnlyCard ? '["CREDIT_CARD"]' : '["PIX", "CREDIT_CARD"]'
  const integrationPaymentRule = integrationRecurringOnlyCard
    ? "Servico recorrente: somente CREDIT_CARD (PIX bloqueado)."
    : "Servico avulso: PIX e CREDIT_CARD permitidos."

  const alwaysEnvBlock = kit?.envBlock || [
    `OMNIFORGE_TENANT=${integrationTenantDomain}`,
    `OMNIFORGE_API_BASE=${integrationApiBase}`,
    "OMNIFORGE_TENANT_SECRET=<tenant-secret>",
    `OMNIFORGE_SERVICE_ID=${integrationServiceValue}`,
  ].join("\n")

  const alwaysSnippet = kit?.snippet || `<script>window.DomainMgr={tenant:"${integrationTenantDomain}",publicKey:"${integrationPublicKey}"};</script>\n<script src="${integrationApiBase}/widget.js" async></script>`

  const alwaysInstructions = kit?.instructions || [
    "Variaveis que voce precisa definir no backend (Edge Function secrets):",
    "",
    `OMNIFORGE_TENANT=${integrationTenantDomain}`,
    `OMNIFORGE_API_BASE=${integrationApiBase}`,
    "OMNIFORGE_TENANT_SECRET=<tenant-secret>",
    `OMNIFORGE_SERVICE_ID=${integrationServiceValue}`,
    "",
    "Snippet para frontend:",
    alwaysSnippet,
    "",
    "Headers obrigatorios no backend -> OmniForge:",
    `- X-Tenant: ${integrationTenantDomain}`,
    "- X-Timestamp: <unix_seconds>",
    '- X-Signature: HMAC_SHA256(tenantSecret, timestamp + "." + rawBody)',
    "- Idempotency-Key: <uuid novo por tentativa>",
    "",
    "Regra global deste hub:",
    "- BOLETO nao e suportado (bloqueado).",
    "",
    "Regra de pagamento deste servico:",
    `- ${integrationPaymentRule}`,
    "",
    "Payload oficial valido (/checkout/session):",
    "{",
    `  "serviceId": ${integrationServiceValue},`,
    '  "externalReference": "pedido-<id-unico>",',
    `  "paymentMethods": ${integrationSamplePaymentMethods},`,
    '  "customer": {',
    '    "externalRef": "cli-<id-unico>",',
    '    "name": "Nome Sobrenome",',
    '    "email": "cliente@dominio.com",',
    '    "cpfCnpj": "39053344705",',
    '    "phone": "11999999999",',
    '    "address": "Rua Vergueiro",',
    '    "addressNumber": "1000",',
    '    "postalCode": "04101900",',
    '    "province": "Vila Mariana",',
    '    "city": "Sao Paulo"',
    "  }",
    "}",
  ].join("\n")

  const alwaysCodexPrompt = kit?.codexPrompt || [
    "Integre o checkout central OmniForge neste site.",
    "1) Configure secrets backend:",
    `OMNIFORGE_TENANT=${integrationTenantDomain}`,
    `OMNIFORGE_API_BASE=${integrationApiBase}`,
    "OMNIFORGE_TENANT_SECRET=<tenant-secret>",
    `OMNIFORGE_SERVICE_ID=${integrationServiceValue}`,
    "",
    "2) Adicione no frontend:",
    alwaysSnippet,
    "",
    "3) Envie POST /checkout/session com headers:",
    `- X-Tenant: ${integrationTenantDomain}`,
    "- X-Timestamp: <unix_seconds>",
    '- X-Signature: HMAC_SHA256(tenantSecret, timestamp + "." + rawBody)',
    "- Idempotency-Key: <uuid novo por tentativa>",
    "",
    "4) BOLETO nao e suportado (bloqueado).",
    integrationRecurringOnlyCard
      ? '5) Para servico recorrente, usar somente paymentMethods: ["CREDIT_CARD"] (sem PIX e sem BOLETO).'
      : '5) Para servico avulso, usar paymentMethods: ["PIX","CREDIT_CARD"] (sem BOLETO).',
    "6) Use payload com serviceId, externalReference e customer completo.",
    "7) Nao enviar customerId sem customer objeto.",
  ].join("\n")

  async function load() {
    setLoading(true)
    setError(null)
    const res = await fetch("/hub/tenants", { cache: "no-store" })
    const json = await res.json().catch(() => null)
    if (!res.ok || !json) {
      setError("Falha ao carregar tenants")
      setLoading(false)
      return
    }
    setTenants((json.tenants || []) as Tenant[])
    setLoading(false)
  }

  useEffect(() => {
    load()
  }, [])

  useEffect(() => {
    if (!integrationTenant) {
      setIntegrationAsaasApiKey("")
      setIntegrationWebhookUrl("")
      setIntegrationWebhookStatus(null)
      setIntegrationWebhookLastTestAt(null)
      return
    }
    setIntegrationAsaasApiKey("")
    setIntegrationWebhookUrl(integrationTenant.asaasWebhook?.url || "")
    setIntegrationWebhookStatus(integrationTenant.asaasWebhook?.status || null)
    setIntegrationWebhookLastTestAt(integrationTenant.asaasWebhook?.lastTestAt || null)
  }, [integrationTenantId, integrationTenant])

  async function copy(text: string) {
    try {
      await navigator.clipboard.writeText(text)
    } catch {
      setError("Nao foi possivel copiar")
    }
  }

  async function createTenant(e: React.FormEvent) {
    e.preventDefault()
    if (!canEdit) return

    const res = await fetch("/hub/tenants", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        domain: domain.trim(),
        name: name.trim(),
        description: tenantDescription.trim(),
        asaasApiKey: createAsaasApiKey.trim() || null,
      }),
    })
    const json = await res.json().catch(() => null)
    if (!res.ok || !json) {
      setError(extractErrorMessage(json, "Falha ao criar tenant"))
      return
    }

    setCreatedSecret(String(json.tenantSecret || ""))
    if (json.webhookSync && typeof json.webhookSync === "object" && json.webhookSync.ok === false) {
      setError(extractErrorMessage(json.webhookSync, "Tenant criado, mas o webhook nao foi configurado."))
    } else {
      setError(null)
    }
    setDomain("")
    setName("")
    setTenantDescription("")
    setCreateAsaasApiKey("")
    await load()
  }

  async function createService(e: React.FormEvent) {
    e.preventDefault()
    if (!canEdit) return
    if (!serviceTenantId) {
      setError("Selecione um tenant")
      return
    }
    const amount = Number(serviceAmount.replace(",", "."))
    if (!Number.isFinite(amount) || amount <= 0) {
      setError("Valor invalido")
      return
    }

    const res = await fetch(`/hub/tenants/${serviceTenantId}/services`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: serviceName.trim(),
        description: serviceDesc.trim(),
        amount,
        chargeKind,
        recurringCycle: chargeKind === "RECURRING" ? cycle : null,
      }),
    })
    const json = await res.json().catch(() => null)
    if (!res.ok || !json) {
      setError("Falha ao cadastrar servico")
      return
    }

    setServiceName("")
    setServiceDesc("")
    setServiceAmount("")
    await load()
    setTab("integrations")
    setIntegrationTenantId(serviceTenantId)
    if (json.id) setIntegrationServiceId(String(json.id))
  }

  async function deleteService(tenantId: number, serviceId: number) {
    if (!canEdit) return
    if (!confirm("Excluir este servico?")) return
    const res = await fetch(`/hub/tenants/${tenantId}/services?serviceId=${serviceId}`, { method: "DELETE" })
    if (!res.ok) {
      setError("Falha ao excluir servico")
      return
    }
    await load()
  }

  async function generateIntegrationKit() {
    if (!integrationTenantId || !integrationServiceId) {
      setError("Selecione tenant e servico")
      return
    }
    setKitLoading(true)
    const res = await fetch(`/hub/tenants/${integrationTenantId}/integration?serviceId=${integrationServiceId}`, {
      cache: "no-store",
    })
    const json = await res.json().catch(() => null)
    if (!res.ok || !json) {
      setError("Falha ao gerar kit")
      setKitLoading(false)
      return
    }
    setKit(json as IntegrationKit)
    setKitLoading(false)
  }

  async function saveAsaasKeyAndSync() {
    if (!integrationTenantId) {
      setError("Selecione um tenant")
      return
    }
    if (!integrationAsaasApiKey.trim()) {
      setError("Informe a chave da API Asaas")
      return
    }

    setWebhookLoading(true)
    setError(null)
    try {
      const res = await fetch(`/hub/tenants/${integrationTenantId}/asaas-key`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ asaasApiKey: integrationAsaasApiKey.trim() }),
      })
      const json = await res.json().catch(() => null)
      if (!res.ok || !json) {
        const message = json?.details || json?.error || "Falha ao salvar chave e sincronizar webhook"
        throw new Error(String(message))
      }

      setIntegrationWebhookUrl(String(json?.webhook?.url || ""))
      setIntegrationWebhookStatus(String(json?.webhook?.status || "active"))
      setIntegrationAsaasApiKey("")
      await load()
    } catch (err) {
      setError(err instanceof Error ? err.message : "Falha ao salvar chave Asaas")
    } finally {
      setWebhookLoading(false)
    }
  }

  async function syncWebhook() {
    if (!integrationTenantId) {
      setError("Selecione um tenant")
      return
    }
    setWebhookLoading(true)
    setError(null)
    try {
      const res = await fetch(`/hub/tenants/${integrationTenantId}/webhook/sync`, { method: "POST" })
      const json = await res.json().catch(() => null)
      if (!res.ok || !json) {
        const message = json?.details || json?.error || "Falha ao sincronizar webhook no Asaas"
        throw new Error(String(message))
      }
      setIntegrationWebhookUrl(String(json.webhookUrl || ""))
      setIntegrationWebhookStatus(String(json.status || "active"))
      await load()
    } catch (err) {
      setError(err instanceof Error ? err.message : "Falha ao sincronizar webhook")
    } finally {
      setWebhookLoading(false)
    }
  }

  async function testWebhook() {
    if (!integrationTenantId) {
      setError("Selecione um tenant")
      return
    }
    setWebhookLoading(true)
    setError(null)
    try {
      const res = await fetch(`/hub/tenants/${integrationTenantId}/webhook/test`, { method: "POST" })
      const json = await res.json().catch(() => null)
      if (!res.ok || !json || !json.ok) {
        const code = json?.status || res.status
        throw new Error(`Teste falhou (HTTP ${code})`)
      }
      setIntegrationWebhookStatus("active")
      setIntegrationWebhookLastTestAt(String(json.lastTestAt || new Date().toISOString()))
      await load()
    } catch (err) {
      setError(err instanceof Error ? err.message : "Falha ao testar webhook")
    } finally {
      setWebhookLoading(false)
    }
  }

  return (
    <div className="space-y-6">
      {error ? <div className="text-sm text-red-500">{error}</div> : null}

      <div className="flex flex-wrap gap-2">
        <Button type="button" variant={tab === "tenants" ? "default" : "outline"} onClick={() => setTab("tenants")}>1. Cadastro de Tenant</Button>
        <Button type="button" variant={tab === "services" ? "default" : "outline"} onClick={() => setTab("services")}>2. Servicos</Button>
        <Button type="button" variant={tab === "integrations" ? "default" : "outline"} onClick={() => setTab("integrations")}>3. Integracoes</Button>
      </div>

      {tab === "tenants" ? (
        <>
          {createdSecret ? (
            <div className="rounded-md border p-4 space-y-2">
              <div className="text-sm font-medium">Tenant criado com sucesso</div>
              <div className="text-xs text-muted-foreground">Proximo passo: cadastrar um servico na aba 2.</div>
              <div className="flex gap-2">
                <Input value={createdSecret} readOnly />
                <Button type="button" variant="outline" onClick={() => copy(createdSecret)}>Copiar secret</Button>
              </div>
            </div>
          ) : null}

          <form className="grid gap-3 lg:grid-cols-3" onSubmit={createTenant}>
            <div><Label>Domain</Label><Input value={domain} onChange={(e) => setDomain(e.target.value)} placeholder="ex: cliente.com.br" required /></div>
            <div><Label>Nome</Label><Input value={name} onChange={(e) => setName(e.target.value)} required /></div>
            <div><Label>Descricao</Label><Input value={tenantDescription} onChange={(e) => setTenantDescription(e.target.value)} /></div>
            <div className="lg:col-span-3"><Label>Asaas API key propria (opcional)</Label><Input type="password" value={createAsaasApiKey} onChange={(e) => setCreateAsaasApiKey(e.target.value)} placeholder="$aact_prod_..." /></div>
            <div className="lg:col-span-3"><Button type="submit" disabled={!canEdit || loading}>Cadastrar tenant</Button></div>
          </form>

          <div className="rounded-md border overflow-x-auto">
            <table className="min-w-[1080px] w-full text-sm">
              <thead>
                <tr className="border-b bg-muted/40 text-left">
                  <th className="p-3">Tenant</th>
                  <th className="p-3">Descricao</th>
                  <th className="p-3">Saude</th>
                  <th className="p-3">Faturamento</th>
                  <th className="p-3">Vendas</th>
                  <th className="p-3">Asaas</th>
                  <th className="p-3">Acoes</th>
                </tr>
              </thead>
              <tbody>
                {tenants.map((t) => (
                  <tr key={t.id} className="border-b align-top">
                    <td className="p-3 whitespace-nowrap">{t.domain}</td>
                    <td className="p-3">{t.description || "-"}</td>
                    <td className={`p-3 whitespace-nowrap font-semibold ${healthClass(t.monitor?.health)}`}>{t.monitor?.health || "INATIVO"}</td>
                    <td className="p-3 whitespace-nowrap">{brl(t.indicators?.revenueTotal || 0)}</td>
                    <td className="p-3 whitespace-nowrap">{t.indicators?.salesTotal || 0}</td>
                    <td className="p-3 whitespace-nowrap">{t.hasOwnAsaasKey ? "Propria" : "Master"}</td>
                    <td className="p-3 whitespace-nowrap">
                      <Button type="button" variant="outline" asChild><Link href={`/dashboard/tenants/${t.id}`}>Gerenciar</Link></Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      ) : null}

      {tab === "services" ? (
        <>
          <form className="grid gap-3 md:grid-cols-2 xl:grid-cols-6" onSubmit={createService}>
            <div>
              <Label>Tenant</Label>
              <Select value={serviceTenantId} onValueChange={setServiceTenantId}>
                <SelectTrigger><SelectValue placeholder="Selecione o tenant" /></SelectTrigger>
                <SelectContent>{tenants.map((t) => <SelectItem key={t.id} value={String(t.id)}>{t.domain}</SelectItem>)}</SelectContent>
              </Select>
            </div>
            <div><Label>Servico</Label><Input value={serviceName} onChange={(e) => setServiceName(e.target.value)} required /></div>
            <div><Label>Descricao</Label><Input value={serviceDesc} onChange={(e) => setServiceDesc(e.target.value)} required /></div>
            <div><Label>Valor</Label><Input inputMode="decimal" value={serviceAmount} onChange={(e) => setServiceAmount(e.target.value)} required /></div>
            <div>
              <Label>Tipo</Label>
              <Select value={chargeKind} onValueChange={(v) => setChargeKind(v as "ONE_TIME" | "RECURRING")}>
                <SelectTrigger><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value="ONE_TIME">Unica</SelectItem><SelectItem value="RECURRING">Recorrente</SelectItem></SelectContent>
              </Select>
            </div>
            <div>
              <Label>Ciclo</Label>
              <Select value={cycle} onValueChange={(v) => setCycle(v as "MONTHLY" | "YEARLY")} disabled={chargeKind !== "RECURRING"}>
                <SelectTrigger><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value="MONTHLY">Mensal</SelectItem><SelectItem value="YEARLY">Anual</SelectItem></SelectContent>
              </Select>
            </div>
            <div className="md:col-span-2 xl:col-span-6"><Button type="submit" disabled={!canEdit || loading}>Cadastrar servico</Button></div>
          </form>

          <div className="rounded-md border overflow-x-auto">
            <table className="min-w-[780px] w-full text-sm">
              <thead>
                <tr className="border-b bg-muted/40 text-left">
                  <th className="p-3">Tenant</th>
                  <th className="p-3">Servico</th>
                  <th className="p-3">Tipo</th>
                  <th className="p-3">Valor</th>
                  <th className="p-3">Acoes</th>
                </tr>
              </thead>
              <tbody>
                {flatServices.map((s) => (
                  <tr className="border-b align-top" key={s.id}>
                    <td className="p-3 whitespace-nowrap">{s.tenantDomain}</td>
                    <td className="p-3">{s.name}</td>
                    <td className="p-3 whitespace-nowrap">{s.charge_kind} {s.recurring_cycle ? `(${s.recurring_cycle})` : ""}</td>
                    <td className="p-3 whitespace-nowrap">R$ {Number(s.amount).toFixed(2)}</td>
                    <td className="p-3 whitespace-nowrap"><Button type="button" variant="outline" onClick={() => deleteService(s.tenant_id, s.id)}>Excluir</Button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      ) : null}

      {tab === "integrations" ? (
        <>
          <div className="rounded-md border p-4 space-y-3">
            <div className="text-sm font-medium">Gerar kit de integracao</div>
            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
              <div>
                <Label>Tenant</Label>
                <Select value={integrationTenantId} onValueChange={(v) => { setIntegrationTenantId(v); setIntegrationServiceId(""); setKit(null) }}>
                  <SelectTrigger><SelectValue placeholder="Selecione o tenant" /></SelectTrigger>
                  <SelectContent>{tenants.map((t) => <SelectItem key={t.id} value={String(t.id)}>{t.domain}</SelectItem>)}</SelectContent>
                </Select>
              </div>
              <div>
                <Label>Servico</Label>
                <Select value={integrationServiceId} onValueChange={setIntegrationServiceId} disabled={!integrationTenantId || servicesForIntegration.length === 0}>
                  <SelectTrigger><SelectValue placeholder="Selecione o servico" /></SelectTrigger>
                  <SelectContent>{servicesForIntegration.map((s) => <SelectItem key={s.id} value={String(s.id)}>{s.name} (#{s.id})</SelectItem>)}</SelectContent>
                </Select>
              </div>
              <div className="xl:col-span-2 flex items-end">
                <Button type="button" onClick={generateIntegrationKit} disabled={!integrationTenantId || !integrationServiceId || kitLoading}>
                  {kitLoading ? "Gerando..." : "Gerar kit"}
                </Button>
              </div>
            </div>
            {integrationTenant && servicesForIntegration.length === 0 ? (
              <div className="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-300">
                Este tenant ainda nao possui servicos. Cadastre na aba 2 para liberar integracao.
              </div>
            ) : null}
          </div>

          <div className="rounded-md border p-4 space-y-4">
            <div className="text-sm font-medium">Webhook Asaas por tenant</div>
            <div className="grid gap-3 md:grid-cols-2">
              <div className="space-y-2 md:col-span-2">
                <Label>Asaas API key (tenant)</Label>
                <div className="flex gap-2">
                  <Input
                    type="password"
                    value={integrationAsaasApiKey}
                    onChange={(e) => setIntegrationAsaasApiKey(e.target.value)}
                    placeholder="$aact_prod_..."
                    disabled={!integrationTenantId}
                  />
                  <Button
                    type="button"
                    onClick={saveAsaasKeyAndSync}
                    disabled={!integrationTenantId || !integrationAsaasApiKey.trim() || webhookLoading}
                  >
                    Salvar e gerar webhook
                  </Button>
                </div>
              </div>

              <div className="space-y-2 md:col-span-2">
                <Label>Webhook gerado</Label>
                <div className="flex gap-2">
                  <Input
                    value={integrationWebhookUrl}
                    readOnly
                    placeholder="Salve a chave Asaas para gerar e sincronizar automaticamente"
                  />
                  <Button
                    type="button"
                    variant="outline"
                    onClick={() => copy(integrationWebhookUrl)}
                    disabled={!integrationWebhookUrl}
                  >
                    Copiar
                  </Button>
                </div>
              </div>

              <div className="text-xs text-muted-foreground md:col-span-2">
                Status: {integrationWebhookStatus || "nao configurado"}
                {integrationWebhookLastTestAt ? ` | Ultimo teste: ${new Date(integrationWebhookLastTestAt).toLocaleString("pt-BR")}` : ""}
              </div>

              <div className="flex gap-2 md:col-span-2">
                <Button
                  type="button"
                  onClick={syncWebhook}
                  disabled={!integrationTenantId || webhookLoading}
                >
                  Sincronizar no Asaas
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  onClick={testWebhook}
                  disabled={!integrationTenantId || !integrationWebhookUrl || webhookLoading}
                >
                  Testar (OK)
                </Button>
              </div>
            </div>
          </div>

          <div className="rounded-md border p-4 space-y-4">
            <div className="text-sm font-medium">{kit ? `Kit: ${kit.tenant.domain} / ${kit.service.name} (ID ${kit.service.id})` : "Kit base de integracao (sempre visivel)"}</div>
            {!kit ? <div className="text-xs text-muted-foreground">Selecione tenant + servico e clique em Gerar kit para preencher com dados reais.</div> : null}
            <div className="space-y-2">
              <Label>Variaveis backend</Label>
              <textarea className="w-full rounded-md border bg-background p-2 text-xs" rows={6} readOnly value={alwaysEnvBlock} />
              <Button type="button" variant="outline" onClick={() => copy(alwaysEnvBlock)}>Copiar variaveis</Button>
            </div>
            <div className="space-y-2">
              <Label>Script frontend</Label>
              <textarea className="w-full rounded-md border bg-background p-2 text-xs" rows={4} readOnly value={alwaysSnippet} />
              <Button type="button" variant="outline" onClick={() => copy(alwaysSnippet)}>Copiar script</Button>
            </div>
            <div className="space-y-2">
              <Label>Instrucoes</Label>
              <textarea className="w-full rounded-md border bg-background p-2 text-xs" rows={12} readOnly value={alwaysInstructions} />
              <Button type="button" variant="outline" onClick={() => copy(alwaysInstructions)}>Copiar instrucoes</Button>
            </div>
            <div className="space-y-2">
              <Label>Prompt para outro Codex</Label>
              <textarea className="w-full rounded-md border bg-background p-2 text-xs" rows={12} readOnly value={alwaysCodexPrompt} />
              <Button type="button" variant="outline" onClick={() => copy(alwaysCodexPrompt)}>Copiar prompt Codex</Button>
            </div>
          </div>
        </>
      ) : null}
    </div>
  )
}
