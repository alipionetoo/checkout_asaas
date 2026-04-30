const PROD = "https://api.asaas.com/v3"
const SANDBOX = "https://api-sandbox.asaas.com/v3"

export async function createCheckoutWithAsaas(input: {
  asaasApiKey: string
  baseUrl?: string
  amount: number
  description: string
  externalReference: string
  customer?: { name?: string; email?: string; cpfCnpj?: string; phone?: string }
  env: "production" | "sandbox"
}) {
  const apiBase = input.env === "sandbox" ? SANDBOX : PROD

  const payload = {
    billingTypes: ["PIX", "CREDIT_CARD"],
    chargeTypes: ["DETACHED"],
    minutesToExpire: 60,
    externalReference: input.externalReference,
    callback: {
      successUrl: `${input.baseUrl || "https://example.com"}/checkout/success`,
      cancelUrl: `${input.baseUrl || "https://example.com"}/checkout/cancel`,
      expiredUrl: `${input.baseUrl || "https://example.com"}/checkout/expired`,
    },
    items: [
      {
        name: "Pagamento",
        description: input.description,
        quantity: 1,
        value: input.amount,
      },
    ],
    customerData: input.customer || undefined,
  }

  const response = await fetch(`${apiBase}/checkouts`, {
    method: "POST",
    headers: {
      accept: "application/json",
      "content-type": "application/json",
      access_token: input.asaasApiKey,
      "User-Agent": "DomainManagerAPI/1.0",
    },
    body: JSON.stringify(payload),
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
