import Link from "next/link"

import { ChartAreaInteractive, type DashboardSeriesPoint } from "@/components/chart-area-interactive"
import { SectionCards, type DashboardSummary } from "@/components/section-cards"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { dmGet } from "@/lib/domain-manager"

type TopTenant = {
  tenantId: number
  domain: string
  revenueTotal: number
  checkoutsTotal: number
}

type TopItem = {
  name: string
  kind: string | null
  totalSessions: number
  openSessions: number
  paidSessions: number
  paidRevenue: number
}

type MetricsPayload = {
  metrics: {
    summary: DashboardSummary
    series: DashboardSeriesPoint[]
    topTenants: TopTenant[]
    topItems: TopItem[]
    openStatusBreakdown?: Record<string, number>
    updatedAt: string
  }
}

const EMPTY_SUMMARY: DashboardSummary = {
  revenueTotal: 0,
  revenue30d: 0,
  revenuePrev30d: 0,
  revenueGrowthPct: 0,
  uniqueCustomers30d: 0,
  activeTenants: 0,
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

function formatDate(value?: string): string {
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

export default async function Page() {
  let summary = EMPTY_SUMMARY
  let series: DashboardSeriesPoint[] = []
  let topTenants: TopTenant[] = []
  let topItems: TopItem[] = []
  let openStatusBreakdown: Record<string, number> = {}
  let updatedAt = ""

  try {
    const response = (await dmGet("/admin/metrics")) as unknown as MetricsPayload
    summary = response?.metrics?.summary ?? EMPTY_SUMMARY
    series = response?.metrics?.series ?? []
    topTenants = response?.metrics?.topTenants ?? []
    topItems = response?.metrics?.topItems ?? []
    openStatusBreakdown = response?.metrics?.openStatusBreakdown ?? {}
    updatedAt = response?.metrics?.updatedAt ?? ""
  } catch {
    // fallback: manter dashboard carregando mesmo com erro temporario da API
  }

  return (
    <>
      <SectionCards summary={summary} openStatusBreakdown={openStatusBreakdown} />

      <div className="px-4 lg:px-6">
        <ChartAreaInteractive data={series} />
      </div>

      <div className="grid gap-4 px-4 lg:px-6 @5xl/main:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Servicos / Produtos Mais Vendidos</CardTitle>
            <CardDescription>Ranking por volume de cobrancas validas. Atualizado em: {formatDate(updatedAt)}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3">
            {topItems.length === 0 ? (
              <div className="text-sm text-muted-foreground">Sem dados para ranking.</div>
            ) : (
              <div className="space-y-3">
                {topItems.map((item, idx) => (
                  <div key={`${item.name}-${idx}`} className="rounded-md border p-3">
                    <div className="flex items-center justify-between gap-4">
                      <div>
                        <div className="text-sm font-medium">{idx + 1}. {item.name}</div>
                        <div className="text-xs text-muted-foreground">{item.kind || "SEM TIPO"}</div>
                      </div>
                      <div className="text-right">
                        <div className="text-sm font-semibold">{item.totalSessions} cobrancas</div>
                        <div className="text-xs text-muted-foreground">{brl(item.paidRevenue)} pagos</div>
                      </div>
                    </div>
                    <div className="mt-2 text-xs text-muted-foreground">
                      {item.openSessions} em aberto | {item.paidSessions} pagas
                    </div>
                  </div>
                ))}
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Top tenants</CardTitle>
            <CardDescription>Ranking por faturamento confirmado. Atualizado em: {formatDate(updatedAt)}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3">
            <div className="flex justify-end">
              <Button asChild variant="outline">
                <Link href="/dashboard/cobrancas">Ver todas as cobrancas</Link>
              </Button>
            </div>

            {topTenants.length === 0 ? (
              <div className="text-sm text-muted-foreground">Sem dados para ranking.</div>
            ) : (
              <div className="space-y-3">
                {topTenants.map((tenant, idx) => (
                  <div key={tenant.tenantId} className="flex items-center justify-between rounded-md border p-2">
                    <div>
                      <div className="text-sm font-medium">{idx + 1}. {tenant.domain}</div>
                      <div className="text-xs text-muted-foreground">{tenant.checkoutsTotal} checkouts</div>
                    </div>
                    <div className="text-sm font-semibold">{brl(tenant.revenueTotal)}</div>
                  </div>
                ))}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </>
  )
}
