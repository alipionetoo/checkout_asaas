import crypto from "node:crypto"

export function randomKey(prefix: string): string {
  return `${prefix}_${crypto.randomBytes(24).toString("hex")}`
}

export function hmacSha256(payload: string, secret: string): string {
  return crypto.createHmac("sha256", secret).update(payload).digest("hex")
}

export function timingSafeEqualHex(a: string, b: string): boolean {
  try {
    const aa = Buffer.from(a, "hex")
    const bb = Buffer.from(b, "hex")
    if (aa.length !== bb.length) return false
    return crypto.timingSafeEqual(aa, bb)
  } catch {
    return false
  }
}
