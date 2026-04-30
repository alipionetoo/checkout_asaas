import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmPost, dmDelete } from "@/lib/domain-manager"

export async function POST(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params
  const body = await req.json()

  try {
    const data = await dmPost(`/admin/tenants/${id}/services`, body)
    return NextResponse.json(data, { status: 201 })
  } catch {
    return NextResponse.json({ error: "create_service_failed" }, { status: 502 })
  }
}

export async function DELETE(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params
  const url = new URL(req.url)
  const serviceId = url.searchParams.get("serviceId")
  if (!serviceId) return NextResponse.json({ error: "missing_service_id" }, { status: 400 })

  try {
    const data = await dmDelete(`/admin/tenants/${id}/services/${serviceId}`)
    return NextResponse.json(data)
  } catch {
    return NextResponse.json({ error: "delete_service_failed" }, { status: 502 })
  }
}
