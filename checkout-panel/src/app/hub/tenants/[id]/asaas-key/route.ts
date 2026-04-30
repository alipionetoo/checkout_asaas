import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmPost, DomainManagerHttpError } from "@/lib/domain-manager"

export async function POST(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params
  const body = await req.json()

  try {
    const data = await dmPost(`/admin/tenants/${id}/asaas-key`, body)
    return NextResponse.json(data)
  } catch (error) {
    if (error instanceof DomainManagerHttpError) {
      return NextResponse.json(error.payload || { error: "update_asaas_key_failed" }, { status: error.status || 502 })
    }
    return NextResponse.json({ error: "update_asaas_key_failed" }, { status: 502 })
  }
}
