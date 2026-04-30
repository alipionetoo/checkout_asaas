import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmGet, dmPost } from "@/lib/domain-manager"

export async function GET(_req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  const { id } = await ctx.params

  try {
    const data = await dmGet(`/admin/tenants/${id}/appearance`)
    return NextResponse.json(data)
  } catch {
    return NextResponse.json({ error: "load_appearance_failed" }, { status: 502 })
  }
}

export async function POST(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params
  const body = await req.json()

  try {
    const data = await dmPost(`/admin/tenants/${id}/appearance`, body)
    return NextResponse.json(data)
  } catch {
    return NextResponse.json({ error: "save_appearance_failed" }, { status: 502 })
  }
}
