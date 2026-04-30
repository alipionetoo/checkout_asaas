import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"

export async function GET() {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  const env = (process.env.ASAAS_ENV || "production").toLowerCase()
  const apiKey = process.env.ASAAS_API_KEY || ""

  return NextResponse.json({
    env,
    configured: Boolean(apiKey),
    keyPrefix: apiKey ? apiKey.slice(0, 12) : null,
  })
}
