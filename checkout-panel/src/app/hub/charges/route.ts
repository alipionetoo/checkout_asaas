import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmGet } from "@/lib/domain-manager"

export async function GET(req: Request) {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  const url = new URL(req.url)
  const query = url.searchParams.toString()

  try {
    const data = await dmGet(`/admin/charges${query ? `?${query}` : ""}`)
    return NextResponse.json(data)
  } catch {
    return NextResponse.json({ error: "backend_unavailable" }, { status: 502 })
  }
}
