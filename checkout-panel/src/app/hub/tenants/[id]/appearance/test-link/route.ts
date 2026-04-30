import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmPost } from "@/lib/domain-manager"

export async function POST(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params
  const body = await req.json()

  try {
    const data = await dmPost(`/admin/tenants/${id}/appearance/test-link`, body)
    return NextResponse.json(data)
  } catch {
    return NextResponse.json({ error: "test_link_failed" }, { status: 502 })
  }
}
