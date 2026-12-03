import { useState, type FormEvent } from 'react'
import type { AuthSessionStore } from '../application/auth-session-store'
import { getAuthErrorMessage } from './auth-error-message'
import './auth-session.css'

export function DeviceVerification({ error, store }: { error?: Error; store: AuthSessionStore }) {
  const [busy, setBusy] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy) return

    const code = String(new FormData(event.currentTarget).get('code') ?? '').trim().toUpperCase()
    setBusy(true)
    await store.verifyDevice(code).catch(() => undefined)
    setBusy(false)
  }

  return (
    <main className="auth-page auth-session-page">
      <section className="auth-card auth-session-card">
        <h1>Подтвердите новое устройство</h1>
        <p>Получите код у администратора и введите его. Этот браузер будет подтверждён на 30 дней.</p>
        <form className="auth-form" onSubmit={submit}>
          <label className="auth-code-field">
            <span>Код из шести символов</span>
            <input name="code" autoComplete="one-time-code" autoCapitalize="characters" spellCheck={false} minLength={6} maxLength={6} required />
          </label>
          <button className="auth-submit" type="submit" disabled={busy}>
            {busy ? 'Проверяем…' : 'Подтвердить'}
          </button>
          <button className="auth-forgot-password" type="button" disabled={busy} onClick={() => store.expireSession()}>
            Вернуться ко входу
          </button>
          {error && <p className="auth-message" role="alert">{getAuthErrorMessage(error)}</p>}
        </form>
      </section>
    </main>
  )
}
