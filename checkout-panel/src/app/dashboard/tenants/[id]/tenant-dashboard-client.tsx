"use client"

import Link from "next/link"
import { useEffect, useState, useTransition } from "react"
import { useRouter } from "next/navigation"

import { ChartAreaInteractive, type DashboardSeriesPoint } from "@/components/chart-area-interactive"
import { SectionCards, type DashboardSummary } from "@/components/section-cards"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"

export type Monitor = {
  health: string
  lastActivityAt?: string | null
  failed24h: number
  success24h: number
}

export type TenantAsaasWebhook = {
  url?: string | null
  status?: string | null
  id?: string | null
  lastTestAt?: string | null
  hasWebhook?: boolean
}

export type TenantInfo = {
  id: number
  domain: string
  name: string
  description?: string | null
  status: string
  publicKey?: string
  hasOwnAsaasKey?: boolean
  mode?: string
  asaasWebhook?: TenantAsaasWebhook
  monitor?: Monitor
}

type ServiceSummary = {
  serviceId: number | null
  name: string
  kind: string
  totalSessions: number
  paidSessions: number
  paidRevenue: number
}

type Charge = {
  id: number
  serviceName: string | null
  externalReference: string | null
  amount: number
  status: string
  checkoutUrl: string | null
  createdAt: string
  customer: {
    name: string | null
    email: string | null
  }
}

export type TenantDashboardResponse = {
  tenant: TenantInfo
  dashboard: {
    summary: DashboardSummary
    series: DashboardSeriesPoint[]
    recent: Charge[]
    statusBreakdown?: Record<string, number>
    services?: ServiceSummary[]
    updatedAt?: string
  }
}

const EMPTY_SUMMARY: DashboardSummary = {
  revenueTotal: 0,
  revenue30d: 0,
  revenuePrev30d: 0,
  revenueGrowthPct: 0,
  uniqueCustomers30d: 0,
  activeTenants: 1,
  paidCheckouts30d: 0,
  totalCheckouts30d: 0,
  approvalRate30d: 0,
  openChargesCount: 0,
  openChargesAmount: 0,
  openOverdueCount: 0,
}

function brl(value: number): string {
  return new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" }).format(value || 0)
}

function formatDate(value?: string | null): string {
  if (!value) return "-"
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return "-"
  return new Intl.DateTimeFormat("pt-BR", {
    timeZone: "America/Sao_Paulo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
    hour12: false,
  }).format(date)
}

function statusVariant(status: string): "default" | "secondary" | "destructive" | "outline" {
  const normalized = (status || "").toUpperCase()
  if (normalized === "RECEIVED" || normalized === "CONFIRMED") return "default"
  if (normalized === "PENDING" || normalized === "ACTIVE") return "secondary"
  if (normalized === "FAILED" || normalized === "CANCELED" || normalized === "OVERDUE" || normalized === "EXPIRED") return "destructive"
  return "outline"
}

function healthVariant(health?: string): "default" | "secondary" | "destructive" | "outline" {
  if (health === "ATIVO") return "default"
  if (health === "DEGRADADO") return "secondary"
  if (health === "INATIVO") return "outline"
  return "outline"
}

function webhookVariant(status?: string | null): "default" | "secondary" | "destructive" | "outline" {
  const normalized = (status || "").toUpperCase()
  if (normalized === "ACTIVE") return "default"
  if (normalized === "ERROR") return "destructive"
  return "outline"
}

function normalizeWebhook(webhook?: TenantAsaasWebhook | null): TenantAsaasWebhook {
  return {
    url: webhook?.url ?? null,
    status: webhook?.status ?? null,
    id: webhook?.id ?? null,
    lastTestAt: webhook?.lastTestAt ?? null,
    hasWebhook: Boolean(webhook?.url),
  }
}

function extractErrorMessage(payload: unknown, fallback: string): string {
  if (!payload || typeof payload !== "object") return fallback

  const record = payload as Record<string, unknown>
  const details = record.details
  if (typeof details === "string" && details.trim()) return details
  if (details && typeof details === "object") {
    try {
      return JSON.stringify(details)
    } catch {
      return fallback
    }
  }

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

export function TenantDashboardClient({
  initialPayload,
  canEdit,
}: {
  initialPayload: TenantDashboardResponse
  canEdit: boolean
}) {
  const router = useRouter()
  const [refreshPending, startRefresh] = useTransition()

  const [tenant, setTenant] = useState<TenantInfo>({
    ...initialPayload.tenant,
    asaasWebhook: normalizeWebhook(initialPayload.tenant.asaasWebhook),
  })
  const [name, setName] = useState(initialPayload.tenant.name)
  const [description, setDescription] = useState(initialPayload.tenant.description || "")
  const [asaasApiKey, setAsaasApiKey] = useState("")
  const [configLoading, setConfigLoading] = useState(false)
  const [integrationLoading, setIntegrationLoading] = useState(false)
  const [configFeedback, setConfigFeedback] = useState<string | null>(null)
  const [configError, setConfigError] = useState<string | null>(null)
  const [integrationFeedback, setIntegrationFeedback] = useState<string | null>(null)
  const [integrationError, setIntegrationError] = useState<string | null>(null)

  useEffect(() => {
    setTenant({
      ...initialPayload.tenant,
      asaasWebhook: normalizeWebhook(initialPayload.tenant.asaasWebhook),
    })
    setName(initialPayload.tenant.name)
    setDescription(initialPayload.tenant.description || "")
  }, [initialPayload])

  const summary = initialPayload.dashboard?.summary ?? EMPTY_SUMMARY
  const series = initialPayload.dashboard?.series ?? []
  const recent = initialPayload.dashboard?.recent ?? []
  const statusBreakdown = initialPayload.dashboard?.statusBreakdown ?? {}
  const services = initialPayload.dashboard?.services ?? []

  function refreshPage() {
    startRefresh(() => {
      router.refresh()
    })
  }

  function applyTenantPatch(nextTenant: Partial<TenantInfo>) {
    setTenant((current) => ({
      ...current,
      ...nextTenant,
      asaasWebhook: normalizeWebhook(nextTenant.asaasWebhook ?? current.asaasWebhook),
    }))
  }

  async function copyWebhookUrl() {
    const webhookUrl = tenant.asaasWebhook?.url || ""
    if (!webhookUrl) return

    try {
      await navigator.clipboard.writeText(webhookUrl)
      setIntegrationFeedback("Webhook copiado.")
      setIntegrationError(null)
    } catch {
      setIntegrationError("Nao foi possivel copiar o webhook.")
    }
  }

  async function saveTenant() {
    if (!canEdit || configLoading) return

    const trimmedName = name.trim()
    if (!trimmedName) {
      setConfigError("Informe o nome do tenant.")
      setConfigFeedback(null)
      return
    }

    setConfigLoading(true)
    setConfigError(null)
    setConfigFeedback(null)

    try {
      const res = await fetch(`/hub/tenants/${tenant.id}`, {
        method: "PATCH",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          name: trimmedName,
          description: description.trim() || null,
        }),
      })
      const json = await res.json().catch(() => null)
      if (!res.ok || !json) {
        throw new Error(extractErrorMessage(json, "Falha ao salvar o tenant."))
      }

      const updatedTenant = json.tenant as TenantInfo | undefined
      if (updatedTenant) {
        applyTenantPatch(updatedTenant)
        setName(updatedTenant.name)
        setDescription(updatedTenant.description || "")
      }

      setConfigFeedback("Tenant atualizado com sucesso.")
      refreshPage()
    } catch (error) {
      setConfigError(error instanceof Error ? error.message : "Falha ao salvar o tenant.")
    } finally {
      setConfigLoading(false)
    }
  }

  async function saveAsaasKeyAndSync() {
    if (!canEdit || integrationLoading) return
    if (!asaasApiKey.trim()) {
      setIntegrationError("Informe a chave da API Asaas.")
      setIntegrationFeedback(null)
      return
    }

    setIntegrationLoading(true)
    setIntegrationError(null)
    setIntegrationFeedback(null)

    try {
      const res = await fetch(`/hub/tenants/${tenant.id}/asaas-key`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ asaasApiKey: asaasApiKey.trim() }),
      })
      const json = await res.json().catch(() => null)
      if (!res.ok || !json) {
        throw new Error(extractErrorMessage(json, "Falha ao salvar a chave Asaas."))
      }

      applyTenantPatch({
        hasOwnAsaasKey: Boolean(json.hasOwnAsaasKey),
        mode: typeof json.mode === "string" ? json.mode : "TENANT",
        asaasWebhook: normalizeWebhook(json.webhook as TenantAsaasWebhook | undefined),
      })
      setAsaasApiKey("")
      setIntegrationFeedback("Chave Asaas salva e webhook sincronizado.")
      refreshPage()
    } catch (error) {
      setIntegrationError(error instanceof Error ? error.message : "Falha ao salvar a chave Asaas.")
    } finally {
      setIntegrationLoading(false)
    }
  }

  async function removeAsaasKey() {
    if (!canEdit || integrationLoading) return

    setIntegrationLoading(true)
    setIntegrationError(null)
    setIntegrationFeedback(null)

    try {
      const res = await fetch(`/hub/tenants/${tenant.id}/asaas-key`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ asaasApiKey: "" }),
      })
      const json = await res.json().catch(() => null)
      if (!res.ok || !json) {
        throw new Error(extractErrorMessage(json, "Falha ao remover a chave propria."))
      }

      applyTenantPatch({
        hasOwnAsaasKey: false,
        mode: typeof json.mode === "string" ? json.mode : "MASTER",
        asaasWebhook: normalizeWebhook(json.webhook as TenantAsaasWebhook | undefined),
      })
      setAsaasApiKey("")
      setIntegrationFeedback("Tenant voltou a usar a chave master.")
      refreshPage()
    } catch (error) {
      setIntegrationError(error instanceof Error ? error.message : "Falha ao remover a chave propria.")
    } finally {
      setIntegrationLoading(false)
    }
  }

  async function syncWebhook() {
    if (!canEdit || integrationLoading) return

    setIntegrationLoading(true)
    setIntegrationError(null)
    setIntegrationFeedback(null)

    try {
      const res = await fetch(`/hub/tenants/${tenant.id}/webhook/sync`, { method: "POST" })
      const json = await res.json().catch(() => null)
      if (!res.ok || !json) {
        throw new Error(extractErrorMessage(json, "Falha ao sincronizar o webhook."))
      }

      applyTenantPatch({
        asaasWebhook: normalizeWebhook(
          (json.webhook as TenantAsaasWebhook | undefined) || {
            url: json.webhookUrl as string | undefined,
            status: json.status as string | undefined,
            id: json.webhookId as string | undefined,
          }
        ),
      })
      setIntegrationFeedback("Webhook sincronizado no Asaas.")
      refreshPage()
    } catch (error) {
      setIntegrationError(error instanceof Error ? error.message : "Falha ao sincronizar o webhook.")
    } finally {
      setIntegrationLoading(false)
    }
  }

  async function testWebhook() {
    if (!canEdit || integrationLoading) return

    setIntegrationLoading(true)
    setIntegrationError(null)
    setIntegrationFeedback(null)

    try {
      const res = await fetch(`/hub/tenants/${tenant.id}/webhook/test`, { method: "POST" })
      const json = await res.json().catch(() => null)
      if (!res.ok || !json || !json.ok) {
        throw new Error(extractErrorMessage(json, `Teste falhou (HTTP ${res.status})`))
      }

      applyTenantPatch({
        asaasWebhook: normalizeWebhook(
          (json.webhook as TenantAsaasWebhook | undefined) || {
            ...tenant.asaasWebhook,
            lastTestAt: typeof json.lastTestAt === "string" ? json.lastTestAt : tenant.asaasWebhook?.lastTestAt,
            status: "active",
          }
        ),
      })
      setIntegrationFeedback("Webhook testado com sucesso.")
      refreshPage()
    } catch (error) {
      setIntegrationError(error instanceof Error ? error.message : "Falha ao testar o webhook.")
    } finally {
      setIntegrationLoading(false)
    }
  }

  return (
    <div className="space-y-4">
      <div className="px-4 lg:px-6 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h1 className="text-xl font-semibold">Dashboard do tenant</h1>
          <p className="text-sm text-muted-foreground">{tenant.domain} - {tenant.name}</p>
        </div>
        <div className="flex gap-2">
          <Button asChild variant="outline">
            <Link href="/dashboard/cobrancas">Ver cobrancas</Link>
          </Button>
          <Button asChild variant="outline">
            <Link href="/dashboard/tenants">Voltar para tenants</Link>
          </Button>
        </div>
      </div>

      <div className="px-4 lg:px-6 grid gap-4 xl:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Configuracoes do tenant</CardTitle>
            <CardDescription>Edite nome e descricao. O dominio permanece fixo apos a criacao.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="grid gap-4 md:grid-cols-2">
              <div className="space-y-2">
                <Label>Domain</Label>
                <Input value={tenant.domain} readOnly />
              </div>
              <div className="space-y-2">
                <Label>Status</Label>
                <div className="flex h-10 items-center">
                  <Badge variant={tenant.status === "active" ? "default" : "outline"}>{tenant.status}</Badge>
                </div>
              </div>
            </div>

            <div className="space-y-2">
              <Label>Nome</Label>
              <Input value={name} onChange={(event) => setName(event.target.value)} disabled={!canEdit || configLoading} />
            </div>

            <div className="space-y-2">
              <Label>Descricao</Label>
              <textarea
                className="min-h-24 w-full rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs outline-none disabled:cursor-not-allowed disabled:opacity-50"
                value={description}
                onChange={(event) => setDescription(event.target.value)}
                disabled={!canEdit || configLoading}
              />
            </div>

            {configError ? <div className="text-sm text-red-500">{configError}</div> : null}
            {configFeedback ? <div className="text-sm text-emerald-500">{configFeedback}</div> : null}

            <Button type="button" onClick={saveTenant} disabled={!canEdit || configLoading || refreshPending}>
              {configLoading ? "Salvando..." : "Salvar tenant"}
            </Button>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Asaas por tenant</CardTitle>
            <CardDescription>Cadastre chave propria, gere webhook e acompanhe o estado da integracao.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="flex flex-wrap items-center gap-2">
              <Badge variant={tenant.hasOwnAsaasKey ? "default" : "secondary"}>
                {tenant.hasOwnAsaasKey ? "Chave propria" : "Modo master"}
              </Badge>
              <Badge variant={webhookVariant(tenant.asaasWebhook?.status)}>
                {tenant.asaasWebhook?.status || "sem webhook"}
              </Badge>
            </div>

            <div className="space-y-2">
              <Label>Nova chave Asaas</Label>
              <Input
                type="password"
                value={asaasApiKey}
                onChange={(event) => setAsaasApiKey(event.target.value)}
                placeholder="$aact_prod_..."
                disabled={!canEdit || integrationLoading}
              />
            </div>

            <div className="flex flex-wrap gap-2">
              <Button
                type="button"
                onClick={saveAsaasKeyAndSync}
                disabled={!canEdit || !asaasApiKey.trim() || integrationLoading || refreshPending}
              >
                {integrationLoading ? "Processando..." : "Salvar chave e gerar webhook"}
              </Button>
              <Button
                type="button"
                variant="outline"
                onClick={removeAsaasKey}
                disabled={!canEdit || !tenant.hasOwnAsaasKey || integrationLoading || refreshPending}
              >
                Remover chave propria
              </Button>
            </div>

            <div className="space-y-2">
              <Label>Webhook gerado</Label>
              <div className="flex gap-2">
                <Input value={tenant.asaasWebhook?.url || ""} readOnly placeholder="Sem webhook configurado" />
                <Button type="button" variant="outline" onClick={copyWebhookUrl} disabled={!tenant.asaasWebhook?.url}>
                  Copiar
                </Button>
              </div>
            </div>

            <div className="grid gap-2 md:grid-cols-2">
              <div className="space-y-1">
                <div className="text-xs text-muted-foreground">Modo atual</div>
                <div className="text-sm font-medium">{tenant.mode || (tenant.hasOwnAsaasKey ? "TENANT" : "MASTER")}</div>
              </div>
              <div className="space-y-1">
                <div className="text-xs text-muted-foreground">Ultimo teste</div>
                <div className="text-sm font-medium">{formatDate(tenant.asaasWebhook?.lastTestAt)}</div>
              </div>
            </div>

            <div className="flex flex-wrap gap-2">
              <Button
                type="button"
                variant="outline"
                onClick={syncWebhook}
                disabled={!canEdit || !tenant.hasOwnAsaasKey || integrationLoading || refreshPending}
              >
                Sincronizar webhook
              </Button>
              <Button
                type="button"
                variant="outline"
                onClick={testWebhook}
                disabled={!canEdit || !tenant.asaasWebhook?.url || integrationLoading || refreshPending}
              >
                Testar webhook
              </Button>
            </div>

            {integrationError ? <div className="text-sm text-red-500">{integrationError}</div> : null}
            {integrationFeedback ? <div className="text-sm text-emerald-500">{integrationFeedback}</div> : null}
          </CardContent>
        </Card>
      </div>

      <div className="px-4 lg:px-6">
        <Card>
          <CardHeader>
            <CardTitle>Monitoramento</CardTitle>
            <CardDescription>Saude e contexto operacional do tenant.</CardDescription>
          </CardHeader>
          <CardContent className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div>
              <div className="text-xs text-muted-foreground">Status monitor</div>
              <Badge variant={healthVariant(tenant.monitor?.health)} className="mt-2">{tenant.monitor?.health || "INATIVO"}</Badge>
            </div>
            <div>
              <div className="text-xs text-muted-foreground">Ultima atividade</div>
              <div className="mt-2 text-sm font-medium">{formatDate(tenant.monitor?.lastActivityAt)}</div>
            </div>
            <div>
              <div className="text-xs text-muted-foreground">Falhas (24h)</div>
              <div className="mt-2 text-sm font-medium">{tenant.monitor?.failed24h ?? 0}</div>
            </div>
            <div>
              <div className="text-xs text-muted-foreground">Sucessos (24h)</div>
              <div className="mt-2 text-sm font-medium">{tenant.monitor?.success24h ?? 0}</div>
            </div>
            {tenant.description ? (
              <div className="md:col-span-2 xl:col-span-4">
                <div className="text-xs text-muted-foreground">Descricao</div>
                <div className="mt-2 text-sm">{tenant.description}</div>
              </div>
            ) : null}
          </CardContent>
        </Card>
      </div>

      <SectionCards summary={summary} openStatusBreakdown={statusBreakdown} />

      <div className="px-4 lg:px-6">
        <ChartAreaInteractive data={series} />
      </div>

      <div className="px-4 lg:px-6 grid gap-4 xl:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Status das cobrancas</CardTitle>
            <CardDescription>Distribuicao total por status.</CardDescription>
          </CardHeader>
          <CardContent>
            {Object.keys(statusBreakdown).length === 0 ? (
              <div className="text-sm text-muted-foreground">Sem cobrancas para este tenant.</div>
            ) : (
              <div className="space-y-2">
                {Object.entries(statusBreakdown).map(([status, total]) => (
                  <div key={status} className="flex items-center justify-between rounded-md border p-2">
                    <Badge variant={statusVariant(status)}>{status}</Badge>
                    <span className="text-sm font-medium">{total}</span>
                  </div>
                ))}
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Servicos do tenant</CardTitle>
            <CardDescription>Performance por servico (pagos e receita).</CardDescription>
          </CardHeader>
          <CardContent>
            {services.length === 0 ? (
              <div className="text-sm text-muted-foreground">Sem dados de servicos ainda.</div>
            ) : (
              <div className="space-y-2">
                {services.map((item) => (
                  <div key={`${item.serviceId ?? "avulso"}-${item.name}`} className="rounded-md border p-2">
                    <div className="flex items-center justify-between gap-2">
                      <div className="text-sm font-medium">{item.name}</div>
                      <div className="text-sm font-semibold">{brl(item.paidRevenue)}</div>
                    </div>
                    <div className="text-xs text-muted-foreground">
                      {item.paidSessions}/{item.totalSessions} pagos - {item.kind}
                    </div>
                  </div>
                ))}
              </div>
            )}
          </CardContent>
        </Card>
      </div>

      <div className="px-4 lg:px-6">
        <Card>
          <CardHeader>
            <CardTitle>Ultimas cobrancas do tenant</CardTitle>
            <CardDescription>Atualizado em {formatDate(initialPayload.dashboard?.updatedAt)}</CardDescription>
          </CardHeader>
          <CardContent>
            <div className="rounded-md border overflow-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b bg-muted/40 text-left">
                    <th className="p-3">ID</th>
                    <th className="p-3">Cliente</th>
                    <th className="p-3">Servico</th>
                    <th className="p-3">Status</th>
                    <th className="p-3">Valor</th>
                    <th className="p-3">Gerada em</th>
                    <th className="p-3">Link</th>
                  </tr>
                </thead>
                <tbody>
                  {recent.length === 0 ? (
                    <tr>
                      <td className="p-4 text-muted-foreground" colSpan={7}>Nenhuma cobranca encontrada.</td>
                    </tr>
                  ) : (
                    recent.map((charge) => (
                      <tr key={charge.id} className="border-b align-top">
                        <td className="p-3 font-medium">#{charge.id}</td>
                        <td className="p-3">
                          <div className="font-medium">{charge.customer?.name || "-"}</div>
                          <div className="text-xs text-muted-foreground">{charge.customer?.email || "-"}</div>
                        </td>
                        <td className="p-3">
                          <div>{charge.serviceName || "-"}</div>
                          <div className="text-xs text-muted-foreground">{charge.externalReference || "-"}</div>
                        </td>
                        <td className="p-3"><Badge variant={statusVariant(charge.status)}>{charge.status}</Badge></td>
                        <td className="p-3 font-semibold">{brl(charge.amount)}</td>
                        <td className="p-3">{formatDate(charge.createdAt)}</td>
                        <td className="p-3">
                          {charge.checkoutUrl ? (
                            <a className="underline text-primary" href={charge.checkoutUrl} target="_blank" rel="noreferrer">Abrir</a>
                          ) : (
                            "-"
                          )}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
