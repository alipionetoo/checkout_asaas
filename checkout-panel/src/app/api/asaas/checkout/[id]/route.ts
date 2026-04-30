import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { getAsaasCheckout } from "@/lib/asaas"

export async function GET(_: Request, { params }: { params: Promise<{ id: string }> }) {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  const { id } = await params
  if (!id) return NextResponse.json({ error: "missing_id" }, { status: 400 })

  try {
    const data = await getAsaasCheckout(id)
    return NextResponse.json(data)
  } catch (e: any) {
    if (e?.message === "missing_asaas_api_key") {
      return NextResponse.json({ error: "missing_asaas_api_key" }, { status: 500 })
    }
    return NextResponse.json({ error: "asaas_request_failed", details: e?.body || e?.message }, { status: e?.status || 502 })
  }
}
