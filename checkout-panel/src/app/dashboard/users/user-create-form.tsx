"use client"

import { useState } from "react"

import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"

export function UserCreateForm({ canCreate }: { canCreate: boolean }) {
  const [name, setName] = useState("")
  const [email, setEmail] = useState("")
  const [password, setPassword] = useState("")
  const [role, setRole] = useState<"admin" | "manager">("manager")
  const [error, setError] = useState("")
  const [ok, setOk] = useState("")
  const [loading, setLoading] = useState(false)

  async function onSubmit(e: React.FormEvent) {
    e.preventDefault()
    setLoading(true)
    setError("")
    setOk("")

    const resp = await fetch("/api/users", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ name, email, password, role }),
    })
    const data = await resp.json()
    setLoading(false)

    if (!resp.ok) {
      setError(data.error || "Falha ao cadastrar")
      return
    }

    setOk("Usuario criado com sucesso")
    setName("")
    setEmail("")
    setPassword("")
    location.reload()
  }

  if (!canCreate) {
    return <p className="text-sm text-muted-foreground">Seu perfil nao pode criar usuarios.</p>
  }

  return (
    <form className="grid grid-cols-1 md:grid-cols-5 gap-3" onSubmit={onSubmit}>
      <div className="space-y-2 md:col-span-1">
        <Label>Nome</Label>
        <Input value={name} onChange={(e) => setName(e.target.value)} required />
      </div>
      <div className="space-y-2 md:col-span-1">
        <Label>E-mail</Label>
        <Input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
      </div>
      <div className="space-y-2 md:col-span-1">
        <Label>Senha</Label>
        <Input type="password" value={password} onChange={(e) => setPassword(e.target.value)} required minLength={8} />
      </div>
      <div className="space-y-2 md:col-span-1">
        <Label>Perfil</Label>
        <select className="w-full h-9 rounded-md border bg-background px-3" value={role} onChange={(e) => setRole(e.target.value as "admin" | "manager")}>
          <option value="manager">manager</option>
          <option value="admin">admin</option>
        </select>
      </div>
      <div className="space-y-2 md:col-span-1 flex items-end">
        <Button className="w-full" type="submit" disabled={loading}>{loading ? "Salvando..." : "Criar usuario"}</Button>
      </div>
      {error ? <p className="text-sm text-destructive md:col-span-5">{error}</p> : null}
      {ok ? <p className="text-sm text-emerald-600 md:col-span-5">{ok}</p> : null}
    </form>
  )
}
