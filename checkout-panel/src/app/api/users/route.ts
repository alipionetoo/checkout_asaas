import { NextResponse } from "next/server"

import { getSessionUser } from "@/lib/auth"
import { createUser, listSafeUsers } from "@/lib/users"

export async function GET() {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })

  return NextResponse.json({ users: await listSafeUsers() })
}

export async function POST(req: Request) {
  const session = await getSessionUser()
  if (!session) return NextResponse.json({ error: "unauthorized" }, { status: 401 })
  if (session.role !== "admin") return NextResponse.json({ error: "forbidden" }, { status: 403 })

  const body = await req.json()
  const name = String(body?.name || "").trim()
  const email = String(body?.email || "").trim().toLowerCase()
  const password = String(body?.password || "")
  const role = body?.role === "admin" ? "admin" : "manager"

  if (!name || !email || !password) {
    return NextResponse.json({ error: "invalid_payload" }, { status: 400 })
  }
  if (password.length < 8) {
    return NextResponse.json({ error: "password_too_short" }, { status: 400 })
  }

  try {
    const user = await createUser({ name, email, password, role })
    return NextResponse.json({ user }, { status: 201 })
  } catch (e) {
    if (e instanceof Error && e.message === "email_already_exists") {
      return NextResponse.json({ error: "email_already_exists" }, { status: 409 })
    }
    return NextResponse.json({ error: "internal_error" }, { status: 500 })
  }
}
