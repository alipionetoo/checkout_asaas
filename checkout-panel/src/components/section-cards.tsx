import { IconTrendingDown, IconTrendingUp } from "@tabler/icons-react"

import { Badge } from "@/components/ui/badge"
import {
  Card,
  CardAction,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"

export type DashboardSummary = {
  revenueTotal: number
  revenue30d: number
  revenuePrev30d: number
  revenueGrowthPct: number
  uniqueCustomers30d: number
  activeTenants: number
  paidCheckouts30d: number
  totalCheckouts30d: number
  approvalRate30d: number
  openChargesCount: number
  openChargesAmount: number
  openOverdueCount: number
}

function brl(value: number): string {
  return new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" }).format(value || 0)
}

function pct(value: number): string {
  return `${value >= 0 ? "+" : ""}${value.toFixed(2)}%`
}

export function SectionCards({
  summary,
  openStatusBreakdown,
}: {
  summary: DashboardSummary
  openStatusBreakdown?: Record<string, number>
}) {
  const growthPositive = summary.revenueGrowthPct >= 0
  const activeOpen = openStatusBreakdown?.ACTIVE ?? 0
  const pendingOpen = openStatusBreakdown?.PENDING ?? 0

  return (
    <div className="*:data-[slot=card]:from-primary/5 *:data-[slot=card]:to-card dark:*:data-[slot=card]:bg-card grid grid-cols-1 gap-4 px-4 *:data-[slot=card]:bg-gradient-to-t *:data-[slot=card]:shadow-xs lg:px-6 @xl/main:grid-cols-2 @4xl/main:grid-cols-3 @7xl/main:grid-cols-5">
      <Card className="@container/card">
        <CardHeader>
          <CardDescription>Faturamento Total</CardDescription>
          <CardTitle className="text-2xl font-semibold tabular-nums @[250px]/card:text-3xl">
            {brl(summary.revenueTotal)}
          </CardTitle>
          <CardAction>
            <Badge variant="outline">
              {growthPositive ? <IconTrendingUp /> : <IconTrendingDown />}
              {pct(summary.revenueGrowthPct)}
            </Badge>
          </CardAction>
        </CardHeader>
        <CardFooter className="flex-col items-start gap-1.5 text-sm">
          <div className="line-clamp-1 flex gap-2 font-medium">
            Variacao de receita (30d) {growthPositive ? <IconTrendingUp className="size-4" /> : <IconTrendingDown className="size-4" />}
          </div>
          <div className="text-muted-foreground">Receita 30 dias: {brl(summary.revenue30d)}</div>
        </CardFooter>
      </Card>

      <Card className="@container/card">
        <CardHeader>
          <CardDescription>Clientes Unicos (30d)</CardDescription>
          <CardTitle className="text-2xl font-semibold tabular-nums @[250px]/card:text-3xl">
            {summary.uniqueCustomers30d.toLocaleString("pt-BR")}
          </CardTitle>
          <CardAction>
            <Badge variant="outline">
              <IconTrendingUp />
              30d
            </Badge>
          </CardAction>
        </CardHeader>
        <CardFooter className="flex-col items-start gap-1.5 text-sm">
          <div className="line-clamp-1 flex gap-2 font-medium">
            Crescimento de base <IconTrendingUp className="size-4" />
          </div>
          <div className="text-muted-foreground">Deduplicado por documento, e-mail ou Asaas ID</div>
        </CardFooter>
      </Card>

      <Card className="@container/card">
        <CardHeader>
          <CardDescription>Tenants Ativos</CardDescription>
          <CardTitle className="text-2xl font-semibold tabular-nums @[250px]/card:text-3xl">
            {summary.activeTenants.toLocaleString("pt-BR")}
          </CardTitle>
          <CardAction>
            <Badge variant="outline">
              <IconTrendingUp />
              online
            </Badge>
          </CardAction>
        </CardHeader>
        <CardFooter className="flex-col items-start gap-1.5 text-sm">
          <div className="line-clamp-1 flex gap-2 font-medium">
            Operacao ativa <IconTrendingUp className="size-4" />
          </div>
          <div className="text-muted-foreground">Contas com status ativo</div>
        </CardFooter>
      </Card>

      <Card className="@container/card">
        <CardHeader>
          <CardDescription>Cobrancas em Aberto</CardDescription>
          <CardTitle className="text-2xl font-semibold tabular-nums @[250px]/card:text-3xl">
            {summary.openChargesCount.toLocaleString("pt-BR")}
          </CardTitle>
          <CardAction>
            <Badge variant={summary.openOverdueCount > 0 ? "destructive" : "outline"}>
              {summary.openOverdueCount.toLocaleString("pt-BR")} vencidas
            </Badge>
          </CardAction>
        </CardHeader>
        <CardFooter className="flex-col items-start gap-1.5 text-sm">
          <div className="line-clamp-1 flex gap-2 font-medium">
            Valor em aberto {brl(summary.openChargesAmount)}
          </div>
          <div className="text-muted-foreground">
            {activeOpen} ativas, {pendingOpen} pendentes, {summary.openOverdueCount} vencidas
          </div>
        </CardFooter>
      </Card>

      <Card className="@container/card">
        <CardHeader>
          <CardDescription>Taxa de Aprovacao (30d)</CardDescription>
          <CardTitle className="text-2xl font-semibold tabular-nums @[250px]/card:text-3xl">
            {summary.approvalRate30d.toFixed(2)}%
          </CardTitle>
          <CardAction>
            <Badge variant="outline">
              <IconTrendingUp />
              {summary.paidCheckouts30d}/{summary.totalCheckouts30d}
            </Badge>
          </CardAction>
        </CardHeader>
        <CardFooter className="flex-col items-start gap-1.5 text-sm">
          <div className="line-clamp-1 flex gap-2 font-medium">
            Checkouts pagos vs total <IconTrendingUp className="size-4" />
          </div>
          <div className="text-muted-foreground">Ultimos 30 dias</div>
        </CardFooter>
      </Card>
    </div>
  )
}
