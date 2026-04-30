const ASAAS_PROD_URL = "https://api.asaas.com/v3"
const ASAAS_SANDBOX_URL = "https://api-sandbox.asaas.com/v3"

export type AsaasBillingType = "PIX" | "CREDIT_CARD" | "BOLETO"

export type CreateCheckoutInput = {
  name: string
  description?: string
  value: number
  quantity?: number
  billingTypes?: AsaasBillingType[]
  chargeTypes?: Array<"DETACHED" | "INSTALLMENT">
  minutesToExpire?: number
}

function getBaseUrl(): string {
  const env = (process.env.ASAAS_ENV || "production").toLowerCase()
  if (env === "sandbox" || env === "hmlg" || env === "homolog") {
    return ASAAS_SANDBOX_URL
  }
  return ASAAS_PROD_URL
}

function getApiKey(): string {
  const key = process.env.ASAAS_API_KEY || ""
  if (!key) throw new Error("missing_asaas_api_key")
  return key
}

async function asaasFetch(path: string, init?: RequestInit): Promise<any> {
  const response = await fetch(`${getBaseUrl()}${path}`, {
    ...init,
    headers: {
      accept: "application/json",
      "content-type": "application/json",
      access_token: getApiKey(),
      "User-Agent": "OmniForgeCheckout/1.0",
      ...(init?.headers || {}),
    },
    cache: "no-store",
  })

  const body = await response.json().catch(() => ({}))
  if (!response.ok) {
    const e: any = new Error("asaas_request_failed")
    e.status = response.status
    e.body = body
    throw e
  }
  return body
}

export async function createAsaasCheckout(input: CreateCheckoutInput): Promise<any> {
  const base = process.env.PUBLIC_BASE_URL || "https://checkout.omniforge.com.br"
  const callback = {
    successUrl: `${base}/success`,
    cancelUrl: `${base}/cancel`,
    expiredUrl: `${base}/expired`,
  }

  const payload = {
    billingTypes: input.billingTypes?.length ? input.billingTypes : ["PIX", "CREDIT_CARD"],
    chargeTypes: input.chargeTypes?.length ? input.chargeTypes : ["DETACHED"],
    minutesToExpire: input.minutesToExpire || 60,
    callback,
    items: [
      {
        name: input.name,
        description: input.description || "Pagamento OmniForge",
        quantity: Number.isInteger(input.quantity) && (input.quantity || 0) > 0 ? input.quantity : 1,
        value: Number(input.value),
      },
    ],
  }

  return asaasFetch("/checkouts", {
    method: "POST",
    body: JSON.stringify(payload),
  })
}

export async function getAsaasCheckout(id: string): Promise<any> {
  return asaasFetch(`/checkouts/${id}`, { method: "GET" })
}
