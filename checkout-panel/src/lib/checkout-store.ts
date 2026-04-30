import { mkdir, readFile, writeFile } from "node:fs/promises"
import path from "node:path"

export type LocalCheckoutRecord = {
  id: string
  provider: "ASAAS"
  asaasCheckoutId: string
  asaasUrl?: string
  amount: number
  status: string
  createdBy: string
  createdAt: string
  raw: any
}

const dataDir = path.join(process.cwd(), "data")
const checkoutsFile = path.join(dataDir, "checkouts.json")
const webhooksFile = path.join(dataDir, "asaas-webhooks.json")

async function ensureDataFiles() {
  await mkdir(dataDir, { recursive: true })
  try { await readFile(checkoutsFile, "utf8") } catch { await writeFile(checkoutsFile, "[]", "utf8") }
  try { await readFile(webhooksFile, "utf8") } catch { await writeFile(webhooksFile, "[]", "utf8") }
}

export async function addCheckout(record: LocalCheckoutRecord) {
  await ensureDataFiles()
  const all = JSON.parse(await readFile(checkoutsFile, "utf8")) as LocalCheckoutRecord[]
  all.unshift(record)
  await writeFile(checkoutsFile, JSON.stringify(all.slice(0, 2000), null, 2), "utf8")
}

export async function listCheckouts(): Promise<LocalCheckoutRecord[]> {
  await ensureDataFiles()
  return JSON.parse(await readFile(checkoutsFile, "utf8")) as LocalCheckoutRecord[]
}

export async function appendWebhook(event: any) {
  await ensureDataFiles()
  const all = JSON.parse(await readFile(webhooksFile, "utf8")) as any[]
  all.unshift(event)
  await writeFile(webhooksFile, JSON.stringify(all.slice(0, 5000), null, 2), "utf8")
}
