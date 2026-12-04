import { authSessionStore } from '../auth/react/auth-runtime'
import { payablesGateway } from './adapters/http-payables-gateway'
import { createPayablesStore } from './application/payables-store'

export const payablesStore = createPayablesStore(payablesGateway, authSessionStore)
export const resetPayables = () => payablesStore.reset()
