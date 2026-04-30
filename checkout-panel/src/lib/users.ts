import { randomBytes, scryptSync, timingSafeEqual } from "node:crypto"
import { mkdir, readFile, writeFile } from "node:fs/promises"
import path from "node:path"

export type AppUser = {
  id: string
  name: string
  email: string
  role: "admin" | "manager"
  passwordHash: string
  createdAt: string
}

const dataDir = path.join(process.cwd(), "data")
const usersFile = path.join(dataDir, "users.json")

function hashPassword(password: string): string {
  const salt = randomBytes(16).toString("hex")
  const hash = scryptSync(password, salt, 64).toString("hex")
  return `${salt}:${hash}`
}

function verifyPassword(password: string, stored: string): boolean {
  const [salt, hash] = stored.split(":")
  if (!salt || !hash) return false
  const computed = scryptSync(password, salt, 64)
  const original = Buffer.from(hash, "hex")
  if (computed.length !== original.length) return false
  return timingSafeEqual(computed, original)
}

async function ensureStore(): Promise<void> {
  await mkdir(dataDir, { recursive: true })

  try {
    await readFile(usersFile, "utf8")
  } catch {
    const bootstrapPass = process.env.ADMIN_BOOTSTRAP_PASSWORD || "Admin@123456!"
    const admin: AppUser = {
      id: randomBytes(8).toString("hex"),
      name: "Administrador",
      email: "admin@omniforge.com.br",
      role: "admin",
      passwordHash: hashPassword(bootstrapPass),
      createdAt: new Date().toISOString(),
    }
    await writeFile(usersFile, JSON.stringify([admin], null, 2), "utf8")
  }
}

export async function readUsers(): Promise<AppUser[]> {
  await ensureStore()
  const raw = await readFile(usersFile, "utf8")
  return JSON.parse(raw) as AppUser[]
}

export async function listSafeUsers(): Promise<Array<Omit<AppUser, "passwordHash">>> {
  const users = await readUsers()
  return users.map(({ passwordHash, ...safe }) => safe)
}

export async function createUser(input: {
  name: string
  email: string
  role: "admin" | "manager"
  password: string
}): Promise<Omit<AppUser, "passwordHash">> {
  const users = await readUsers()
  const email = input.email.trim().toLowerCase()

  if (users.some((u) => u.email.toLowerCase() === email)) {
    throw new Error("email_already_exists")
  }

  const user: AppUser = {
    id: randomBytes(8).toString("hex"),
    name: input.name.trim(),
    email,
    role: input.role,
    passwordHash: hashPassword(input.password),
    createdAt: new Date().toISOString(),
  }

  users.push(user)
  await writeFile(usersFile, JSON.stringify(users, null, 2), "utf8")

  const { passwordHash, ...safe } = user
  return safe
}

export async function authenticate(email: string, password: string): Promise<Omit<AppUser, "passwordHash"> | null> {
  const users = await readUsers()
  const user = users.find((u) => u.email.toLowerCase() === email.trim().toLowerCase())
  if (!user) return null
  if (!verifyPassword(password, user.passwordHash)) return null
  const { passwordHash, ...safe } = user
  return safe
}
