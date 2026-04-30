import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmPatch, DomainManagerHttpError } from "@/lib/domain-manager"

export async function PATCH(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params
  const body = await req.json()

  try {
    const data = await dmPatch(`/admin/tenants/${id}`, body)
    return NextResponse.json(data)
  } catch (error) {
    if (error instanceof DomainManagerHttpError) {
      return NextResponse.json(error.payload || { error: "update_tenant_failed" }, { status: error.status || 502 })
    }
    return NextResponse.json({ error: "update_tenant_failed" }, { status: 502 })
  }
}
