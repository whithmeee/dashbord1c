import type { AuthSession } from '../domain/auth-session'
import type { AuthGateway, LoginCredentials, LoginResult } from './auth-gateway'
import { type AuthSessionState, withStateError } from './auth-session-state'
import { createAuthSessionVerification } from './auth-session-verification'

export interface AuthSessionStore {
  getSnapshot(): AuthSessionState
  subscribe(listener: () => void): () => void
  restore(): Promise<void>
  login(credentials: LoginCredentials): Promise<void>
  logout(): Promise<void>
  verifyDevice(code: string): Promise<void>
  verifyEmail(code: string): Promise<void>
  resendEmailCode(): Promise<string>
  expireSession(): void
}

export function createAuthSessionStore(gateway: AuthGateway): AuthSessionStore {
  let state: AuthSessionState = { status: 'checking' }
  let revision = 0
  let restoreRequest: Promise<void> | undefined
  let loginRequest: Promise<void> | undefined
  const listeners = new Set<() => void>()

  function publish(nextState: AuthSessionState): void {
    state = nextState
    listeners.forEach((listener) => listener())
  }

  function current(operationRevision: number): boolean {
    return revision === operationRevision
  }

  async function resolveSession(session: AuthSession): Promise<AuthSessionState> {
    switch (session.type) {
      case 'company':
        return session.account.emailVerified
          ? { status: 'authenticated-client', session }
          : { status: 'verification-required-owner', session }
      case 'admin':
        return { status: 'authenticated-admin-unavailable', session }
      case 'employee': {
        const access = await gateway.probeEmployeeAccess()

        return access === 'allowed'
          ? { status: 'authenticated-client', session }
          : { status: 'verification-required-employee', session }
      }
    }
  }

  function normalizeError(error: unknown): Error {
    return error instanceof Error ? error : new Error('Unknown auth failure')
  }

  async function restoreSession(operationRevision: number): Promise<void> {
    try {
      const session = await gateway.getSession()
      const nextState = await resolveSession(session)
      if (current(operationRevision)) {
        publish(nextState)
      }
    } catch (error) {
      if (!current(operationRevision)) {
        return
      }
      if (isUnauthorized(error)) {
        publish({ status: 'guest' })
        return
      }
      publish({ status: 'unavailable', error: normalizeError(error) })
    }
  }

  function restore(): Promise<void> {
    if (restoreRequest) {
      return restoreRequest
    }
    const request = restoreSession(revision).finally(() => {
      if (restoreRequest === request) {
        restoreRequest = undefined
      }
    })
    restoreRequest = request

    return request
  }

  function login(credentials: LoginCredentials): Promise<void> {
    if (!loginRequest) publish({ status: 'signing-in' })
    return signIn(() => gateway.login(credentials), 'guest')
  }

  function verifyDevice(code: string): Promise<void> {
    if (state.status !== 'verification-required-device') return Promise.resolve()
    return signIn(() => gateway.verifyDevice(code), 'verification-required-device')
  }

  function signIn(
    load: () => Promise<LoginResult>,
    failureState: 'guest' | 'verification-required-device',
  ): Promise<void> {
    if (loginRequest) {
      return loginRequest
    }
    const operationRevision = ++revision
    const request = load()
      .then((result): AuthSessionState | Promise<AuthSessionState> => result.type === 'device_verification_required'
        ? { status: 'verification-required-device' }
        : resolveSession(result))
      .then((nextState) => {
        if (current(operationRevision)) {
          publish(nextState)
        }
      })
      .catch((error: unknown) => {
        if (current(operationRevision)) {
          publish({ status: failureState, error: normalizeError(error) })
        }
        throw error
      })
      .finally(() => {
        if (loginRequest === request) {
          loginRequest = undefined
        }
      })
    loginRequest = request

    return request
  }

  async function logout(): Promise<void> {
    const operationRevision = ++revision
    const previousState = state
    try {
      await gateway.logout()
      if (current(operationRevision)) {
        publish({ status: 'guest' })
      }
    } catch (error) {
      if (!current(operationRevision)) {
        return
      }
      if (isUnauthorized(error)) {
        publish({ status: 'guest' })
        return
      }
      publish(withStateError(previousState, normalizeError(error)))
      throw error
    }
  }

  const verification = createAuthSessionVerification({
    gateway,
    getState: () => state,
    resolveSession,
    publish,
    startOperation: () => ++revision,
    isCurrent: current,
  })

  return {
    getSnapshot: () => state,
    subscribe(listener) {
      listeners.add(listener)
      return () => listeners.delete(listener)
    },
    restore,
    login,
    logout,
    verifyDevice,
    verifyEmail: verification.verifyEmail,
    resendEmailCode: verification.resendEmailCode,
    expireSession() {
      revision += 1
      publish({ status: 'guest' })
    },
  }
}

function isUnauthorized(error: unknown): boolean {
  return (
    error instanceof Error &&
    'status' in error &&
    error.status === 401
  )
}
