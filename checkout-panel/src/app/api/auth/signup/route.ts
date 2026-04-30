import { NextResponse } from "next/server"

import { createSessionToken, sessionCookieName } from "@/lib/auth"
import { createUser } from "@/lib/users"

export async function POST(req: Request) {
  const body = await req.json()
  const name = String(body?.name || "").trim()
  const email = String(body?.email || "").trim().toLowerCase()
  const password = String(body?.password || "")

  if (!name || !email || !password) {
    return NextResponse.json({ error: "invalid_payload" }, { status: 400 })
  }
  if (password.length < 8) {
    return NextResponse.json({ error: "password_too_short" }, { status: 400 })
  }

  try {
    const user = await createUser({ name, email, password, role: "manager" })
    const token = createSessionToken(user)
    const response = NextResponse.json({ ok: true, user }, { status: 201 })

    response.cookies.set(sessionCookieName(), token, {
      httpOnly: true,
      secure: true,
      sameSite: "lax",
      path: "/",
      maxAge: 60 * 60 * 12,
    })

    return response
  } catch (e) {
    if (e instanceof Error && e.message === "email_already_exists") {
      return NextResponse.json({ error: "email_already_exists" }, { status: 409 })
    }
    return NextResponse.json({ error: "internal_error" }, { status: 500 })
  }
}
