"use client"

import Link from "next/link"
import { useRouter } from "next/navigation"
import { useState } from "react"

import styles from "./login-form.module.css"

const heroImages = [
  "https://pub-c86dcb094ea14d3887ecb8d519b16bab.r2.dev/Gemini_Generated_Image_2slteg2slteg2slt.png",
  "https://pub-c86dcb094ea14d3887ecb8d519b16bab.r2.dev/Gemini_Generated_Image_4s6rv64s6rv64s6r.png",
  "https://pub-c86dcb094ea14d3887ecb8d519b16bab.r2.dev/Gemini_Generated_Image_bnbd2rbnbd2rbnbd%20(1).png",
  "https://pub-c86dcb094ea14d3887ecb8d519b16bab.r2.dev/Gemini_Generated_Image_i7turwi7turwi7tu.png",
  "https://pub-c86dcb094ea14d3887ecb8d519b16bab.r2.dev/Gemini_Generated_Image_jja9snjja9snjja9%20(1).png",
  "https://pub-c86dcb094ea14d3887ecb8d519b16bab.r2.dev/Gemini_Generated_Image_k8pp09k8pp09k8pp.png",
  "https://pub-c86dcb094ea14d3887ecb8d519b16bab.r2.dev/Gemini_Generated_Image_pkvs3mpkvs3mpkvs.png",
]

export function SignupForm() {
  const router = useRouter()
  const [name, setName] = useState("")
  const [email, setEmail] = useState("")
  const [password, setPassword] = useState("")
  const [confirmPassword, setConfirmPassword] = useState("")
  const [accepted, setAccepted] = useState(false)
  const [showPassword, setShowPassword] = useState(false)
  const [showConfirmPassword, setShowConfirmPassword] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState("")
  const [selectedImage] = useState(() => heroImages[Math.floor(Math.random() * heroImages.length)])

  async function onSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault()
    setError("")

    const normalizedName = name.trim()
    const normalizedEmail = email.trim().toLowerCase()

    if (!normalizedName || !normalizedEmail || !password || !confirmPassword) {
      setError("Preencha todos os campos obrigatorios.")
      return
    }
    if (password !== confirmPassword) {
      setError("As senhas nao conferem.")
      return
    }
    if (password.length < 8) {
      setError("A senha deve ter no minimo 8 caracteres.")
      return
    }
    if (!accepted) {
      setError("Aceite os termos para continuar.")
      return
    }

    setLoading(true)

    const resp = await fetch("/api/auth/signup", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ name: normalizedName, email: normalizedEmail, password }),
    })

    const data = await resp.json().catch(() => null)
    setLoading(false)

    if (!resp.ok) {
      if (data?.error === "email_already_exists") {
        setError("Ja existe uma conta com esse e-mail.")
        return
      }
      if (data?.error === "password_too_short") {
        setError("A senha deve ter no minimo 8 caracteres.")
        return
      }
      setError("Nao foi possivel criar sua conta.")
      return
    }

    router.push("/dashboard")
    router.refresh()
  }

  return (
    <div className={styles.page}>
      <main className={styles.layout}>
        <section className={styles.hero}>
          <div
            className={styles.heroImage}
            style={{ backgroundImage: `url("${selectedImage}")` }}
            aria-hidden="true"
          />
        </section>

        <section className={styles.panel}>
          <div className={styles.card}>
            <div className={styles.pretitle}>CRIAR SUA CONTA</div>
            <p className={styles.platform}>Checkout OmniForge</p>
            <h1 className={styles.title}>Comece agora</h1>
            <p className={styles.subtitle}>Crie seu acesso para entrar no painel</p>

            <form className={styles.form} onSubmit={onSubmit}>
              <label className={styles.label} htmlFor="name">
                Nome completo
              </label>
              <div className={styles.inputWrap}>
                <input
                  id="name"
                  name="name"
                  type="text"
                  className={styles.input}
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="Seu nome"
                  autoComplete="name"
                  required
                />
              </div>

              <label className={styles.label} htmlFor="email">
                E-mail
              </label>
              <div className={styles.inputWrap}>
                <input
                  id="email"
                  name="email"
                  type="email"
                  className={styles.input}
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="nome@empresa.com.br"
                  autoComplete="email"
                  required
                />
              </div>

              <label className={styles.label} htmlFor="password">
                Senha
              </label>
              <div className={styles.inputWrap}>
                <input
                  id="password"
                  name="password"
                  type={showPassword ? "text" : "password"}
                  className={styles.input}
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="Minimo de 8 caracteres"
                  autoComplete="new-password"
                  required
                />
                <button
                  type="button"
                  className={styles.eyeButton}
                  onClick={() => setShowPassword((state) => !state)}
                >
                  {showPassword ? "ocultar" : "mostrar"}
                </button>
              </div>

              <label className={styles.label} htmlFor="confirmPassword">
                Confirmar senha
              </label>
              <div className={styles.inputWrap}>
                <input
                  id="confirmPassword"
                  name="confirmPassword"
                  type={showConfirmPassword ? "text" : "password"}
                  className={styles.input}
                  value={confirmPassword}
                  onChange={(e) => setConfirmPassword(e.target.value)}
                  placeholder="Repita sua senha"
                  autoComplete="new-password"
                  required
                />
                <button
                  type="button"
                  className={styles.eyeButton}
                  onClick={() => setShowConfirmPassword((state) => !state)}
                >
                  {showConfirmPassword ? "ocultar" : "mostrar"}
                </button>
              </div>

              <label className={styles.checkRow}>
                <input type="checkbox" checked={accepted} onChange={(e) => setAccepted(e.target.checked)} />
                <span>Aceito os termos e condicoes de uso do painel.</span>
              </label>

              <button className={styles.submit} type="submit" disabled={loading}>
                {loading ? "CRIANDO..." : "CRIAR CONTA"}
              </button>

              {error ? <div className={styles.error}>{error}</div> : null}
            </form>

            <div className={styles.divider}>OU</div>

            <div className={styles.footer}>
              Ja tem uma conta?
              <Link href="/login" className={styles.cta}>
                ACESSE AGORA
              </Link>
            </div>
          </div>
        </section>
      </main>
    </div>
  )
}
