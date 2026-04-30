import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmPost, DomainManagerHttpError } from "@/lib/domain-manager"

export async function POST(_req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params

  try {
    const data = await dmPost(`/admin/tenants/${id}/webhook/test`, {})
    return NextResponse.json(data)
  } catch (error) {
    if (error instanceof DomainManagerHttpError) {
      return NextResponse.json(error.payload || { error: "test_webhook_failed" }, { status: error.status || 502 })
    }
    return NextResponse.json({ error: "test_webhook_failed" }, { status: 502 })
  }
}
