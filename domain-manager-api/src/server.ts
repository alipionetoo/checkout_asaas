import Fastify from "fastify"
import helmet from "@fastify/helmet"
import cors from "@fastify/cors"
import rateLimit from "@fastify/rate-limit"
import jwt from "@fastify/jwt"
import { z } from "zod"

import { env } from "./env.js"
import { prisma } from "./prisma.js"
import { createCheckoutWithAsaas } from "./asaas.js"
import { hmacSha256, randomKey, timingSafeEqualHex } from "./security.js"

const app = Fastify({ logger: true })

await app.register(helmet)
await app.register(rateLimit, { global: false })
await app.register(jwt, { secret: env.ADMIN_JWT_SECRET })

await app.register(cors, {
  origin: async (origin: string | undefined) => {
    if (!origin) return true
    const host = new URL(origin).hostname
    const found = await prisma.tenant.findFirst({ where: { domain: host, status: "active" } })
    return Boolean(found)
  },
})

app.get('/health', async () => ({ ok: true, service: 'domain-manager-api' }))

app.post('/admin/login', async (req, reply) => {
  const body = z.object({ username: z.string(), password: z.string() }).parse(req.body)
  if (body.username !== env.ADMIN_USER || body.password !== env.ADMIN_PASSWORD) {
    return reply.code(401).send({ error: 'invalid_credentials' })
  }

  const token = await reply.jwtSign({ role: 'admin' }, { expiresIn: '8h' })
  return { token }
})

app.addHook('preHandler', async (req, reply) => {
  if (!req.url.startsWith('/admin') || req.url === '/admin/login') return
  try {
    await req.jwtVerify()
  } catch {
    return reply.code(401).send({ error: 'unauthorized' })
  }
})

app.post('/admin/tenants', async (req, reply) => {
  const body = z.object({ domain: z.string().min(3), name: z.string().min(2), asaasApiKey: z.string().optional() }).parse(req.body)

  const publicKey = randomKey('pk_live')
  const tenantSecret = randomKey('sk_live')
  const secretRef = `tenant:${body.domain}:v1`

  const tenant = await prisma.tenant.create({
    data: {
      domain: body.domain.toLowerCase(),
      name: body.name,
      publicKey,
      secretRef,
      asaasApiKey: body.asaasApiKey,
      status: 'active',
    },
  })

  await prisma.tenantSecret.create({
    data: {
      tenantId: tenant.id,
      secret: tenantSecret,
    },
  })

  const installSnippet = `<script>window.DomainMgr={tenant:"${tenant.domain}",publicKey:"${publicKey}"};</script><script src="${env.BASE_URL || 'https://api.example.com'}/widget.js" async></script>`

  return reply.code(201).send({ tenantId: tenant.id, publicKey, tenantSecret, installSnippet })
})

app.post('/admin/tenants/:id/modules', async (req, reply) => {
  const params = z.object({ id: z.string() }).parse(req.params)
  const body = z.object({ type: z.string(), config: z.record(z.string(), z.any()) }).parse(req.body)

  const module = await prisma.module.create({
    data: { tenantId: params.id, type: body.type, configJson: body.config },
  })

  return reply.code(201).send(module)
})

app.post('/admin/tenants/:id/rotate-secret', async (req, reply) => {
  const params = z.object({ id: z.string() }).parse(req.params)
  const tenantSecret = randomKey('sk_live')

  await prisma.tenantSecret.upsert({
    where: { tenantId: params.id },
    update: { secret: tenantSecret },
    create: { tenantId: params.id, secret: tenantSecret },
  })

  return { tenantId: params.id, newSecret: tenantSecret }
})

app.post('/v1/checkout/session', { config: { rateLimit: { max: 100, timeWindow: '1 minute' } } }, async (req, reply) => {
  const tenantDomain = String(req.headers['x-tenant'] || '')
  const signature = String(req.headers['x-signature'] || '')
  const ts = String(req.headers['x-timestamp'] || '')

  if (!tenantDomain || !signature || !ts) {
    return reply.code(400).send({ error: 'missing_auth_headers' })
  }

  const tsNum = Number(ts)
  if (!Number.isFinite(tsNum) || Math.abs(Math.floor(Date.now() / 1000) - tsNum) > 300) {
    return reply.code(401).send({ error: 'timestamp_out_of_window' })
  }

  const tenant = await prisma.tenant.findFirst({ where: { domain: tenantDomain.toLowerCase(), status: 'active' } })
  if (!tenant) return reply.code(403).send({ error: 'tenant_not_found' })

  const tenantSecret = await prisma.tenantSecret.findUnique({ where: { tenantId: tenant.id } })
  if (!tenantSecret) return reply.code(500).send({ error: 'tenant_secret_not_found' })

  const rawBody = JSON.stringify(req.body || {})
  const expected = hmacSha256(`${ts}.${rawBody}`, tenantSecret.secret)
  if (!timingSafeEqualHex(signature, expected)) {
    return reply.code(401).send({ error: 'invalid_signature' })
  }

  const replayKey = `${ts}:${signature}`
  try {
    await prisma.requestNonce.create({ data: { tenantId: tenant.id, nonce: replayKey } })
  } catch {
    return reply.code(409).send({ error: 'replay_detected' })
  }

  const body = z.object({
    amount: z.number().positive(),
    description: z.string().min(1),
    customer: z.object({ name: z.string().optional(), email: z.string().optional(), cpfCnpj: z.string().optional(), phone: z.string().optional() }).optional(),
    metadata: z.record(z.string(), z.any()).optional(),
    externalReference: z.string().optional(),
  }).parse(req.body)

  if (!tenant.asaasApiKey) return reply.code(400).send({ error: 'tenant_asaas_not_configured' })

  const provisional = await prisma.checkoutSession.create({
    data: {
      tenantId: tenant.id,
      amount: body.amount,
      status: 'PENDING',
      externalReference: body.externalReference,
    },
  })

  try {
    const asaas = await createCheckoutWithAsaas({
      asaasApiKey: tenant.asaasApiKey,
      amount: body.amount,
      description: body.description,
      customer: body.customer,
      externalReference: body.externalReference || provisional.id,
      env: env.ASAAS_ENV,
      baseUrl: env.BASE_URL,
    })

    const checkoutUrl = String(asaas?.url || asaas?.link || '')

    const updated = await prisma.checkoutSession.update({
      where: { id: provisional.id },
      data: {
        status: String(asaas?.status || 'ACTIVE'),
        checkoutUrl,
        asaasCheckoutId: String(asaas?.id || ''),
        rawProvider: asaas,
      },
    })

    return { sessionId: updated.id, checkoutUrl: updated.checkoutUrl }
  } catch (e: any) {
    await prisma.checkoutSession.update({ where: { id: provisional.id }, data: { status: 'FAILED', rawProvider: e?.body || { message: String(e) } } })
    return reply.code(e?.status || 502).send({ error: 'asaas_error', details: e?.body || null })
  }
})

app.post('/webhooks/asaas', async (req, reply) => {
  const token = String(req.headers['x-webhook-token'] || '')
  if (token !== env.ASAAS_WEBHOOK_TOKEN) return reply.code(401).send({ error: 'invalid_webhook_token' })

  const payload = req.body as any
  const eventType = String(payload?.event || payload?.type || 'UNKNOWN')
  const providerId = String(payload?.id || `${eventType}:${Date.now()}`)

  try {
    await prisma.webhookEvent.create({ data: { provider: 'asaas', eventType, providerId, payload: payload || {} } })
  } catch {
    return { ok: true, deduped: true }
  }

  return { ok: true }
})

app.get('/widget.js', async (_req, reply) => {
  const js = `(()=>{const cfg=window.DomainMgr||{};window.DomainMgrCheckout=async function(payload){const r=await fetch('/v1/widget/token',{method:'POST',headers:{'content-type':'application/json'},body:JSON.stringify({tenant:cfg.tenant,publicKey:cfg.publicKey})});const t=await r.json();return {token:t.token,payload};};})();`
  reply.type('application/javascript').send(js)
})

app.post('/v1/widget/token', async (req, reply) => {
  const body = z.object({ tenant: z.string(), publicKey: z.string() }).parse(req.body)
  const found = await prisma.tenant.findFirst({ where: { domain: body.tenant, publicKey: body.publicKey, status: 'active' } })
  if (!found) return reply.code(403).send({ error: 'invalid_widget_identity' })

  const token = await app.jwt.sign({ tenantId: found.id, domain: found.domain }, { expiresIn: '5m' })
  return { token }
})

const port = Number(env.PORT)
await app.listen({ host: '0.0.0.0', port })
