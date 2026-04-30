import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmGet } from "@/lib/domain-manager"

export async function GET(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  const { id } = await ctx.params
  const url = new URL(req.url)
  const serviceId = url.searchParams.get("serviceId")
  if (!serviceId) return NextResponse.json({ error: "missing_service_id" }, { status: 400 })

  try {
    const data = await dmGet(`/admin/tenants/${id}/integration?serviceId=${encodeURIComponent(serviceId)}`)
    return NextResponse.json(data)
  } catch {
    return NextResponse.json({ error: "integration_kit_failed" }, { status: 502 })
  }
}
