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

export function LoginForm() {
  const router = useRouter()
  const [email, setEmail] = useState("admin@omniforge.com.br")
  const [password, setPassword] = useState("")
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState("")
  const [showPassword, setShowPassword] = useState(false)
  const [helperMessage, setHelperMessage] = useState("")
  const [selectedImage] = useState(() => heroImages[Math.floor(Math.random() * heroImages.length)])

  async function onSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault()
    setLoading(true)
    setError("")
    setHelperMessage("")

    const normalizedEmail = email.trim().toLowerCase()
    if (!normalizedEmail || !password) {
      setLoading(false)
      setError("Informe e-mail e senha.")
      return
    }

    const resp = await fetch("/api/auth/login", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ email: normalizedEmail, password }),
    })

    const data = await resp.json().catch(() => null)
    setLoading(false)

    if (!resp.ok) {
      setError(data?.error || "Falha ao autenticar.")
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
            <div className={styles.pretitle}>ACESSE SUA CONTA</div>
            <p className={styles.platform}>Checkout OmniForge</p>
            <h1 className={styles.title}>Bem-vindo!</h1>
            <p className={styles.subtitle}>Entre com suas credenciais para continuar</p>

            <form className={styles.form} onSubmit={onSubmit}>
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

              <div className={styles.labelRow}>
                <label className={styles.label} htmlFor="password">
                  Senha
                </label>
                <button
                  type="button"
                  className={styles.forgot}
                  onClick={() => {
                    setError("")
                    setHelperMessage("Recuperacao de senha ainda nao esta disponivel neste painel.")
                  }}
                >
                  Esqueceu a senha?
                </button>
              </div>

              <div className={styles.inputWrap}>
                <input
                  id="password"
                  name="password"
                  type={showPassword ? "text" : "password"}
                  className={styles.input}
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="Digite sua senha"
                  autoComplete="current-password"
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

              <button className={styles.submit} type="submit" disabled={loading}>
                {loading ? "ENTRANDO..." : "ENTRAR"}
              </button>

              {error ? <div className={styles.error}>{error}</div> : null}
              {helperMessage ? <div className={styles.success}>{helperMessage}</div> : null}
            </form>

            <div className={styles.divider}>OU</div>

            <div className={styles.footer}>
              Nao tem uma conta?
              <Link href="/signup" className={styles.cta}>
                CRIE SUA CONTA AGORA
              </Link>
            </div>
          </div>
        </section>
      </main>
    </div>
  )
}
