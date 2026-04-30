import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { getSessionUser } from "@/lib/auth"
import { redirect } from "next/navigation"

import { TenantsClient } from "./tenants-client"

export default async function TenantsPage() {
  const session = await getSessionUser()
  if (!session) redirect("/login")

  return (
    <div className="px-4 lg:px-6 space-y-4">
      <Card>
        <CardHeader>
          <CardTitle>Tenants e Servicos</CardTitle>
          <CardDescription>Gestao centralizada no painel shadcn.</CardDescription>
        </CardHeader>
        <CardContent>
          <TenantsClient canEdit={session.role === "admin"} />
        </CardContent>
      </Card>
    </div>
  )
}
