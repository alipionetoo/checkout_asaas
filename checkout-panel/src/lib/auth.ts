import { createHmac } from "node:crypto"
import { cookies } from "next/headers"

export type SessionUser = {
  id: string
  name: string
  email: string
  role: "admin" | "manager"
}

type SessionPayload = SessionUser & { exp: number }

const cookieName = "checkout_session"

function getSecret(): string {
  return process.env.SESSION_SECRET || "change-this-secret-in-production"
}

function b64(input: string): string {
  return Buffer.from(input, "utf8").toString("base64url")
}

function ub64(input: string): string {
  return Buffer.from(input, "base64url").toString("utf8")
}

function sign(data: string): string {
  return createHmac("sha256", getSecret()).update(data).digest("base64url")
}

export function createSessionToken(user: SessionUser): string {
  const payload: SessionPayload = {
    ...user,
    exp: Math.floor(Date.now() / 1000) + 60 * 60 * 12,
  }
  const payloadEncoded = b64(JSON.stringify(payload))
  const signature = sign(payloadEncoded)
  return `${payloadEncoded}.${signature}`
}

export function verifySessionToken(token: string): SessionUser | null {
  const [payloadEncoded, signature] = token.split(".")
  if (!payloadEncoded || !signature) return null
  if (sign(payloadEncoded) !== signature) return null

  try {
    const payload = JSON.parse(ub64(payloadEncoded)) as SessionPayload
    if (!payload.exp || payload.exp < Math.floor(Date.now() / 1000)) return null
    return {
      id: payload.id,
      name: payload.name,
      email: payload.email,
      role: payload.role,
    }
  } catch {
    return null
  }
}

export async function getSessionUser(): Promise<SessionUser | null> {
  const store = await cookies()
  const token = store.get(cookieName)?.value
  if (!token) return null
  return verifySessionToken(token)
}

export function sessionCookieName(): string {
  return cookieName
}
