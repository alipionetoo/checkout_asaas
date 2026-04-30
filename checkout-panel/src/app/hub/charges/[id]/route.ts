import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { dmDelete, dmPost, DomainManagerHttpError } from "@/lib/domain-manager"

function serializeDomainManagerError(error: unknown, fallback: { error: string }) {
  if (error instanceof DomainManagerHttpError) {
    return {
      status: error.status || 502,
      payload: error.payload ?? fallback,
    }
  }

  if (error && typeof error === "object") {
    const maybeStatus = "status" in error ? Number(error.status) : NaN
    const maybePayload = "payload" in error ? error.payload : undefined

    if (Number.isFinite(maybeStatus) && maybeStatus > 0) {
      return {
        status: maybeStatus,
        payload: (maybePayload && typeof maybePayload === "object") ? maybePayload : fallback,
      }
    }
  }

  return { status: 502, payload: fallback }
}

export async function POST(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params
  const body = (await req.json()) as { action?: "sync" | "resend" }
  const action = body?.action

  if (!action || !["sync", "resend"].includes(action)) {
    return NextResponse.json({ error: "invalid_action" }, { status: 400 })
  }

  try {
    const path = action === "sync" ? `/admin/charges/${id}/sync` : `/admin/charges/${id}/resend`
    const data = await dmPost(path, {})
    return NextResponse.json(data)
  } catch (error) {
    const { status, payload } = serializeDomainManagerError(error, { error: "action_failed" })
    return NextResponse.json(payload, { status })
  }
}

export async function DELETE(_req: Request, ctx: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session || session.role !== "admin") {
    return NextResponse.json({ error: "forbidden" }, { status: 403 })
  }

  const { id } = await ctx.params

  try {
    const data = await dmDelete(`/admin/charges/${id}`)
    return NextResponse.json(data)
  } catch (error) {
    const { status, payload } = serializeDomainManagerError(error, { error: "delete_failed" })
    return NextResponse.json(payload, { status })
  }
}
