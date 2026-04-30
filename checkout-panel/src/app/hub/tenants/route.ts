import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { DomainManagerHttpError, dmDelete, dmGet, dmPost } from "@/lib/domain-manager"

export async function GET() {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  try {
    const data = await dmGet("/admin/tenants")
    return NextResponse.json(data)
  } catch {
    return NextResponse.json({ error: "backend_unavailable" }, { status: 502 })
  }
}

export async function POST(req: Request) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const body = await req.json()
  try {
    const data = await dmPost("/admin/tenants", body)
    return NextResponse.json(data, { status: 201 })
  } catch (error) {
    if (error instanceof DomainManagerHttpError) {
      return NextResponse.json(error.payload || { error: "create_tenant_failed" }, { status: error.status || 502 })
    }
    return NextResponse.json({ error: "create_tenant_failed" }, { status: 502 })
  }
}

export async function DELETE(req: Request) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const url = new URL(req.url)
  const id = url.searchParams.get("id")
  if (!id) return NextResponse.json({ error: "missing_id" }, { status: 400 })

  try {
    const data = await dmDelete(`/admin/tenants/${id}`)
    return NextResponse.json(data)
  } catch {
    return NextResponse.json({ error: "delete_tenant_failed" }, { status: 502 })
  }
}
