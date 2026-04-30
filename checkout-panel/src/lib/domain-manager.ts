import "server-only"

type JsonValue = Record<string, unknown>

const baseUrl = process.env.DOMAIN_MANAGER_API_BASE || "https://checkout.omniforge.com.br/api"
const adminEmail = process.env.DOMAIN_MANAGER_ADMIN_USER || "admin@omniforge.com.br"
const adminPassword = process.env.DOMAIN_MANAGER_ADMIN_PASSWORD || "Admin@123456!"

export class DomainManagerHttpError extends Error {
  status: number
  payload: JsonValue | null

  constructor(message: string, status: number, payload: JsonValue | null = null) {
    super(message)
    this.name = "DomainManagerHttpError"
    this.status = status
    this.payload = payload
  }
}

async function parseJsonResponse(res: Response): Promise<JsonValue> {
  const contentType = (res.headers.get("content-type") || "").toLowerCase()
  const text = await res.text()

  if (text === "") {
    return {}
  }

  if (!contentType.includes("application/json")) {
    return { message: text }
  }

  try {
    return JSON.parse(text) as JsonValue
  } catch {
    throw new DomainManagerHttpError(`domain_manager_invalid_json_${res.status}`, res.status, {
      error: "domain_manager_invalid_json",
      message: text,
    })
  }
}

async function getAdminToken(): Promise<string> {
  const res = await fetch(`${baseUrl}/admin/login`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ email: adminEmail, password: adminPassword }),
    cache: "no-store",
  })

  if (!res.ok) {
    throw new Error(`domain_manager_login_failed_${res.status}`)
  }

  const json = (await res.json()) as { token?: string }
  if (!json.token) throw new Error("domain_manager_missing_token")
  return json.token
}

async function dmRequest(path: string, init: RequestInit): Promise<JsonValue> {
  const token = await getAdminToken()
  const res = await fetch(`${baseUrl}${path}`, {
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: "application/json",
      ...(init.body ? { "Content-Type": "application/json" } : {}),
      ...(init.headers || {}),
    },
    ...init,
    cache: "no-store",
  })
  const data = await parseJsonResponse(res)
  if (!res.ok) {
    throw new DomainManagerHttpError(`domain_manager_request_failed_${res.status}`, res.status, data)
  }
  return data
}

export async function dmGet(path: string): Promise<JsonValue> {
  return dmRequest(path, { method: "GET" })
}

export async function dmPost(path: string, body: JsonValue): Promise<JsonValue> {
  return dmRequest(path, {
    method: "POST",
    body: JSON.stringify(body),
  })
}

export async function dmPatch(path: string, body: JsonValue): Promise<JsonValue> {
  return dmRequest(path, {
    method: "PATCH",
    body: JSON.stringify(body),
  })
}

export async function dmDelete(path: string): Promise<JsonValue> {
  return dmRequest(path, { method: "DELETE" })
}
