import { NextResponse } from "next/server"

import { createSessionToken, sessionCookieName } from "@/lib/auth"
import { authenticate } from "@/lib/users"

export async function POST(req: Request) {
  const body = await req.json()
  const email = String(body?.email || "")
  const password = String(body?.password || "")

  if (!email || !password) {
    return NextResponse.json({ error: "email_and_password_required" }, { status: 400 })
  }

  const user = await authenticate(email, password)
  if (!user) {
    return NextResponse.json({ error: "invalid_credentials" }, { status: 401 })
  }

  const token = createSessionToken(user)
  const response = NextResponse.json({ ok: true, user })
  response.cookies.set(sessionCookieName(), token, {
    httpOnly: true,
    secure: true,
    sameSite: "lax",
    path: "/",
    maxAge: 60 * 60 * 12,
  })
  return response
}
