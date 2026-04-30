import { z } from "zod"

const schema = z.object({
  PORT: z.string().default("3000"),
  NODE_ENV: z.string().default("development"),
  DATABASE_URL: z.string().min(1),
  MASTER_KEY: z.string().min(8),
  ADMIN_USER: z.string().min(1),
  ADMIN_PASSWORD: z.string().min(1),
  ADMIN_JWT_SECRET: z.string().min(8),
  ASAAS_ENV: z.enum(["production", "sandbox"]).default("production"),
  ASAAS_WEBHOOK_TOKEN: z.string().min(8),
  BASE_URL: z.string().url().optional(),
})

export const env = schema.parse(process.env)
