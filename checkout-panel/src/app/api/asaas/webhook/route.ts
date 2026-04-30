import { NextResponse } from "next/server"

import { appendWebhook } from "@/lib/checkout-store"

export async function POST(req: Request) {
  const token = process.env.ASAAS_WEBHOOK_TOKEN || ""
  const headerToken = req.headers.get("x-webhook-token") || ""

  if (token && token !== headerToken) {
    return NextResponse.json({ error: "invalid_webhook_token" }, { status: 401 })
  }

  const payload = await req.json().catch(() => ({}))
  const wrapped = {
    receivedAt: new Date().toISOString(),
    headers: {
      "asaas-access-token": req.headers.get("asaas-access-token") || null,
      "x-webhook-token": headerToken || null,
    },
    payload,
  }

  await appendWebhook(wrapped)
  return NextResponse.json({ ok: true })
}
