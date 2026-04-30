"use client"

import { useEffect, useState } from "react"

import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"

type Charge = {
  id: number
  tenantId: number
  tenantDomain: string
  serviceId: number | null
  serviceName: string | null
  externalReference: string | null
  amount: number
  status: string
  kind: string
  checkoutUrl: string | null
  asaasCheckoutId: string | null
  asaasSubscriptionId: string | null
  asaasCustomerId: string | null
  createdAt: string
  updatedAt: string
  isPaid?: boolean
  deletion?: {
    deletedAt: string | null
    deletedInAsaasAt: string | null
    asaasPaymentId: string | null
    reason: string | null
  }
  customer: {
    name: string | null
    email: string | null
    cpfCnpj: string | null
    phone: string | null
    externalRef: string | null
  }
  meta: {
    paymentMethods: string[] | null
    metadata: Record<string, unknown> | null
  }
}

type ChargesResponse = {
  charges: Charge[]
  pagination: {
    page: number
    perPage: number
    total: number
    totalPages: number
  }
  summary: {
    count: number
    amountTotal: number
  }
  filters: {
    tenants: { id: number; domain: string }[]
    statuses: string[]
    applied: {
      tenantId: number | null
      status: string | null
      search: string | null
    }
  }
}

type ChargeQuery = {
  page: number
  perPage: number
  tenantId: string
  status: string
  search: string
}

function brl(value: number): string {
  return new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" }).format(value || 0)
}

function statusVariant(status: string): "default" | "secondary" | "destructive" | "outline" {
  const normalized = (status || "").toUpperCase()
  if (normalized === "RECEIVED" || normalized === "CONFIRMED") return "default"
  if (normalized === "PENDING" || normalized === "ACTIVE") return "secondary"
  if (normalized === "FAILED" || normalized === "CANCELED" || normalized === "OVERDUE" || normalized === "EXPIRED" || normalized === "DELETED") return "destructive"
  return "outline"
}

function maskDoc(value: string | null): string {
  if (!value) return "-"
  const digits = value.replace(/\D/g, "")
  if (digits.length === 11) return digits.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, "$1.$2.$3-$4")
  if (digits.length === 14) return digits.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, "$1.$2.$3/$4-$5")
  return value
}

function isPaid(status: string): boolean {
  const s = (status || "").toUpperCase()
  return s === "RECEIVED" || s === "CONFIRMED"
}

function formatDateTime(value: string): string {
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

function extractErrorMessage(json: unknown, fallback: string): string {
  if (!json || typeof json !== "object") return fallback

  const payload = json as {
    message?: unknown
    error?: unknown
    details?: unknown
  }

  if (typeof payload.message === "string" && payload.message.trim()) return payload.message
  if (typeof payload.error === "string" && payload.error.trim()) return payload.error
  if (typeof payload.details === "string" && payload.details.trim()) return payload.details
  return fallback
}

async function fetchCharges(query: ChargeQuery) {
  const params = new URLSearchParams()
  params.set("page", String(query.page))
  params.set("perPage", String(query.perPage))
  if (query.tenantId !== "all") params.set("tenantId", query.tenantId)
  if (query.status !== "all") params.set("status", query.status)
  if (query.search.trim()) params.set("search", query.search.trim())

  const res = await fetch(`/hub/charges?${params.toString()}`, { cache: "no-store" })
  const json = (await res.json()) as ChargesResponse | { error?: string }
  return { res, json }
}


export function ChargesClient({ canManage }: { canManage: boolean }) {
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [actionLoading, setActionLoading] = useState<string | null>(null)

  const [charges, setCharges] = useState<Charge[]>([])
  const [summary, setSummary] = useState<{ count: number; amountTotal: number }>({ count: 0, amountTotal: 0 })
  const [pagination, setPagination] = useState({ page: 1, perPage: 25, total: 0, totalPages: 1 })
  const [tenants, setTenants] = useState<{ id: number; domain: string }[]>([])
  const [statuses, setStatuses] = useState<string[]>([])

  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(25)
  const [tenantId, setTenantId] = useState("all")
  const [status, setStatus] = useState("all")
  const [searchInput, setSearchInput] = useState("")
  const [search, setSearch] = useState("")

  async function load(paramsOverride?: Partial<ChargeQuery>) {
    setLoading(true)
    setError(null)

    const { res, json } = await fetchCharges({
      page: paramsOverride?.page ?? page,
      perPage: paramsOverride?.perPage ?? perPage,
      tenantId: paramsOverride?.tenantId ?? tenantId,
      status: paramsOverride?.status ?? status,
      search: paramsOverride?.search ?? search,
    })

    if (!res.ok) {
      setError("Falha ao carregar cobrancas")
      setLoading(false)
      return
    }

    const payload = json as ChargesResponse
    setCharges(payload.charges || [])
    setSummary(payload.summary || { count: 0, amountTotal: 0 })
    setPagination(payload.pagination || { page: 1, perPage, total: 0, totalPages: 1 })
    setTenants(payload.filters?.tenants || [])
    setStatuses(payload.filters?.statuses || [])
    setLoading(false)
  }

  useEffect(() => {
    let cancelled = false

    void Promise.resolve().then(async () => {
      if (cancelled) return
      setLoading(true)
      setError(null)

      const { res, json } = await fetchCharges({ page, perPage, tenantId, status, search })
      if (cancelled) return

      if (!res.ok) {
        setError("Falha ao carregar cobrancas")
        setLoading(false)
        return
      }

      const payload = json as ChargesResponse
      setCharges(payload.charges || [])
      setSummary(payload.summary || { count: 0, amountTotal: 0 })
      setPagination(payload.pagination || { page: 1, perPage, total: 0, totalPages: 1 })
      setTenants(payload.filters?.tenants || [])
      setStatuses(payload.filters?.statuses || [])
      setLoading(false)
    })

    return () => {
      cancelled = true
    }
  }, [page, perPage, tenantId, status, search])

  function applySearch(e: React.FormEvent) {
    e.preventDefault()
    setPage(1)
    setSearch(searchInput)
  }

  async function runAction(id: number, action: "sync" | "resend" | "delete") {
    if (!canManage) return

    if (action === "delete") {
      const ok = window.confirm("Excluir esta cobranca no painel e no Asaas? O registro sera mantido localmente como excluido.")
      if (!ok) return
    }

    setActionLoading(`${action}-${id}`)
    setError(null)

    const res = await fetch(`/hub/charges/${id}`, {
      method: action === "delete" ? "DELETE" : "POST",
      headers: action === "delete" ? undefined : { "Content-Type": "application/json" },
      body: action === "delete" ? undefined : JSON.stringify({ action }),
    })

    const json = await res.json().catch(() => ({}))

    if (!res.ok) {
      setError(extractErrorMessage(json, action === "sync" ? "Falha ao atualizar status" : action === "resend" ? "Falha ao reenviar cobranca" : "Falha ao excluir cobranca"))
      setActionLoading(null)
      return
    }

    if (action === "resend") {
      const url = json?.newCharge?.checkoutUrl
      if (typeof url === "string" && url) {
        window.open(url, "_blank", "noopener,noreferrer")
      }
    }

    await load()
    setActionLoading(null)
  }

  return (
    <div className="space-y-4">
      {error ? <div className="text-sm text-red-500">{error}</div> : null}

      <div className="grid gap-3 md:grid-cols-6">
        <div>
          <Label>Total de cobrancas</Label>
          <Input value={String(summary.count)} readOnly />
        </div>
        <div>
          <Label>Valor total listado</Label>
          <Input value={brl(summary.amountTotal)} readOnly />
        </div>
        <div>
          <Label>Por pagina</Label>
          <Select value={String(perPage)} onValueChange={(v) => { setPage(1); setPerPage(Number(v)) }}>
            <SelectTrigger><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="10">10</SelectItem>
              <SelectItem value="25">25</SelectItem>
              <SelectItem value="50">50</SelectItem>
              <SelectItem value="100">100</SelectItem>
            </SelectContent>
          </Select>
        </div>
        <div>
          <Label>Tenant</Label>
          <Select value={tenantId} onValueChange={(v) => { setPage(1); setTenantId(v) }}>
            <SelectTrigger><SelectValue placeholder="Todos" /></SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Todos</SelectItem>
              {tenants.map((t) => <SelectItem key={t.id} value={String(t.id)}>{t.domain}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        <div>
          <Label>Status</Label>
          <Select value={status} onValueChange={(v) => { setPage(1); setStatus(v) }}>
            <SelectTrigger><SelectValue placeholder="Todos" /></SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Todos</SelectItem>
              {statuses.map((s) => <SelectItem key={s} value={s}>{s}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        <form className="flex items-end gap-2" onSubmit={applySearch}>
          <div className="grow">
            <Label>Busca</Label>
            <Input value={searchInput} onChange={(e) => setSearchInput(e.target.value)} placeholder="cliente, cpf, tenant, referencia" />
          </div>
          <Button type="submit">Buscar</Button>
        </form>
      </div>

      <div className="rounded-md border overflow-auto">
        <table className="w-full text-sm">
          <thead>
            <tr className="border-b bg-muted/40 text-left">
              <th className="p-3">ID</th>
              <th className="p-3">Tenant</th>
              <th className="p-3">Cliente</th>
              <th className="p-3">Servico</th>
              <th className="p-3">Status</th>
              <th className="p-3">Pago?</th>
              <th className="p-3">Valor</th>
              <th className="p-3">Gerada em</th>
              <th className="p-3">Link</th>
              <th className="p-3">Acoes</th>
            </tr>
          </thead>
          <tbody>
            {charges.length === 0 ? (
              <tr>
                <td className="p-4 text-muted-foreground" colSpan={10}>{loading ? "Carregando..." : "Nenhuma cobranca encontrada."}</td>
              </tr>
            ) : (
              charges.map((c) => {
                const paid = typeof c.isPaid === "boolean" ? c.isPaid : isPaid(c.status)
                const deleted = (c.status || "").toUpperCase() === "DELETED"
                return (
                  <tr key={c.id} className="border-b align-top">
                    <td className="p-3 font-medium">#{c.id}</td>
                    <td className="p-3">{c.tenantDomain}</td>
                    <td className="p-3">
                      <div className="font-medium">{c.customer?.name || "-"}</div>
                      <div className="text-xs text-muted-foreground">{c.customer?.email || "-"}</div>
                      <div className="text-xs text-muted-foreground">{maskDoc(c.customer?.cpfCnpj || null)}</div>
                    </td>
                    <td className="p-3">
                      <div>{c.serviceName || c.kind || "-"}</div>
                      <div className="text-xs text-muted-foreground">{c.externalReference || "-"}</div>
                    </td>
                    <td className="p-3">
                      <Badge variant={statusVariant(c.status)}>{c.status}</Badge>
                      {deleted && c.deletion?.deletedAt ? (
                        <div className="mt-1 text-xs text-muted-foreground">
                          {c.deletion.reason === "missing_in_asaas"
                            ? "Excluida localmente; nao encontrada no Asaas."
                            : `Excluida em ${formatDateTime(c.deletion.deletedAt)}`}
                        </div>
                      ) : null}
                    </td>
                    <td className="p-3">
                      <Badge variant={paid ? "default" : "outline"}>{paid ? "Sim" : "Nao"}</Badge>
                    </td>
                    <td className="p-3 font-semibold">{brl(c.amount)}</td>
                    <td className="p-3">{formatDateTime(c.createdAt)}</td>
                    <td className="p-3">
                      {c.checkoutUrl ? (
                        <a className="underline text-primary" href={c.checkoutUrl} target="_blank" rel="noreferrer">Abrir</a>
                      ) : (
                        "-"
                      )}
                    </td>
                    <td className="p-3">
                      <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" disabled={!canManage || !!actionLoading || deleted} onClick={() => runAction(c.id, "sync")}>
                          {actionLoading === `sync-${c.id}` ? "Sync..." : "Atualizar"}
                        </Button>
                        <Button variant="outline" size="sm" disabled={!canManage || !!actionLoading || deleted} onClick={() => runAction(c.id, "resend")}>
                          {actionLoading === `resend-${c.id}` ? "Reenviando..." : "Reenviar"}
                        </Button>
                        <Button variant="destructive" size="sm" disabled={!canManage || !!actionLoading || deleted || paid} onClick={() => runAction(c.id, "delete")}>
                          {actionLoading === `delete-${c.id}` ? "Excluindo..." : deleted ? "Excluida" : "Excluir"}
                        </Button>
                      </div>
                    </td>
                  </tr>
                )
              })
            )}
          </tbody>
        </table>
      </div>

      <div className="flex items-center justify-between">
        <div className="text-xs text-muted-foreground">
          Pagina {pagination.page} de {Math.max(pagination.totalPages || 1, 1)} - {pagination.total} registros
        </div>
        <div className="flex gap-2">
          <Button
            variant="outline"
            disabled={pagination.page <= 1 || loading}
            onClick={() => setPage((p) => Math.max(1, p - 1))}
          >
            Anterior
          </Button>
          <Button
            variant="outline"
            disabled={pagination.page >= Math.max(pagination.totalPages || 1, 1) || loading}
            onClick={() => setPage((p) => p + 1)}
          >
            Proxima
          </Button>
        </div>
      </div>
    </div>
  )
}
