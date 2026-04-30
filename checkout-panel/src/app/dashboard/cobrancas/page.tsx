import { redirect } from "next/navigation"

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { getSessionUser } from "@/lib/auth"

import { ChargesClient } from "./charges-client"

export default async function ChargesPage() {
  const session = await getSessionUser()
  if (!session) redirect("/login")

  return (
    <div className="px-4 lg:px-6 space-y-4">
      <Card>
        <CardHeader>
          <CardTitle>Cobrancas</CardTitle>
          <CardDescription>Lista completa das cobrancas geradas e de quem sao.</CardDescription>
        </CardHeader>
        <CardContent>
          <ChargesClient canManage={session.role === "admin"} />
        </CardContent>
      </Card>
    </div>
  )
}
