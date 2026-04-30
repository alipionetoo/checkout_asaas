import { randomUUID } from "node:crypto"
import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { createAsaasCheckout } from "@/lib/asaas"
import { addCheckout, listCheckouts } from "@/lib/checkout-store"

export async function GET() {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  const data = await listCheckouts()
  return NextResponse.json({ checkouts: data })
}

export async function POST(req: Request) {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  const body = await req.json()
  const name = String(body?.name || "").trim()
  const description = String(body?.description || "").trim()
  const value = Number(body?.value)
  const quantity = body?.quantity ? Number(body.quantity) : 1

  if (!name || !Number.isFinite(value) || value <= 0) {
    return NextResponse.json({ error: "invalid_payload" }, { status: 400 })
  }

  try {
    const asaas = await createAsaasCheckout({
      name,
      description,
      value,
      quantity,
      billingTypes: ["PIX", "CREDIT_CARD"],
      chargeTypes: ["DETACHED"],
    })

    const localRecord = {
      id: randomUUID(),
      provider: "ASAAS" as const,
      asaasCheckoutId: String(asaas?.id || ""),
      asaasUrl: String(asaas?.url || asaas?.link || ""),
      amount: value,
      status: String(asaas?.status || "PENDING"),
      createdBy: session.email,
      createdAt: new Date().toISOString(),
      raw: asaas,
    }

    await addCheckout(localRecord)

    return NextResponse.json({
      checkoutId: localRecord.id,
      asaasCheckoutId: localRecord.asaasCheckoutId,
      url: localRecord.asaasUrl,
      status: localRecord.status,
      raw: asaas,
    }, { status: 201 })
  } catch (e: any) {
    if (e?.message === "missing_asaas_api_key") {
      return NextResponse.json({ error: "missing_asaas_api_key" }, { status: 500 })
    }
    return NextResponse.json({ error: "asaas_request_failed", details: e?.body || e?.message }, { status: e?.status || 502 })
  }
}
