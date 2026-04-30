import Link from "next/link"
import { notFound, redirect } from "next/navigation"

import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { getSessionUser } from "@/lib/auth"
import { dmGet } from "@/lib/domain-manager"

import { TenantDashboardClient, type TenantDashboardResponse } from "./tenant-dashboard-client"

export default async function TenantDashboardPage({ params }: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session) redirect("/login")

  const { id } = await params
  const tenantId = Number(id)
  if (!Number.isFinite(tenantId) || tenantId <= 0) notFound()

  let payload: TenantDashboardResponse | null = null

  try {
    payload = (await dmGet(`/admin/tenants/${tenantId}/dashboard`)) as unknown as TenantDashboardResponse
  } catch {
    payload = null
  }

  if (!payload) {
    return (
      <div className="px-4 lg:px-6 space-y-4">
        <Card>
          <CardHeader>
            <CardTitle>Dashboard por tenant</CardTitle>
            <CardDescription>Nao foi possivel carregar os dados deste tenant.</CardDescription>
          </CardHeader>
          <CardContent>
            <Button asChild variant="outline">
              <Link href="/dashboard/tenants">Voltar para tenants</Link>
            </Button>
          </CardContent>
        </Card>
      </div>
    )
  }

  return <TenantDashboardClient initialPayload={payload} canEdit={session.role === "admin"} />
}
