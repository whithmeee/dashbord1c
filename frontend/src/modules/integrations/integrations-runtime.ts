import { authSessionStore } from '../auth/react/auth-runtime'
import { integrationGateway, integrationOptionsGateway } from './adapters/http/http-integration-gateway'
import { createIntegrationsStore } from './application/integrations-store'

export const integrationsStore = createIntegrationsStore(integrationGateway, authSessionStore)

export const integrationOptionsStore = createIntegrationsStore(integrationOptionsGateway, authSessionStore)

export function resetIntegrations(): void {
  integrationsStore.reset()
  integrationOptionsStore.reset()
}
