import { api } from '../../shared/api'

type Choice = { id: number; name: string }

export type AutomationSectionKind = 'receivables' | 'data_quality' | 'unf_orders' | 'documents' | 'month_close'
export type AutomationKind = AutomationSectionKind | 'receivables_unpaid' | 'data_quality_duplicates' | 'documents_duplicates'

export type RuleInput = {
  kind?: AutomationKind
  integration_id: number
  employee_id: number | null
  minimum_amount?: number
  age?: number
  order_status_key?: string
  waiting_days?: number
  closing_day?: number
  order_assignees?: { manager_key: string; employee_id: number }[]
  time: string
  weekdays: boolean
  timezone: string
}

export type AutomationRule = RuleInput & {
  kind: AutomationKind
  minimum_amount: number
  age: number
  id: number
  order_status_name?: string | null
  next_run_at: string | null
  assign_to_owner: boolean
  integration: Choice
  employee: Choice | null
}

export type AutomationFinding = {
  counterparty_key: string
  counterparty: string
  amount: number
  age: number
  open_url: string | null
  details?: string | null
  related_links?: { label: string; url: string | null }[] | null
}

export type AutomationPreview = {
  total: number
  complete: boolean
  items: AutomationFinding[]
  waiting?: number
  starts_on?: string
  closing_on?: string
}

type RunStatus = 'queued' | 'succeeded' | 'failed' | 'skipped'

export type AutomationRun = {
  id: number
  automation_rule_id: number
  status: RunStatus
  scheduled_at: string
  matches: number
  created_tasks: number
  closed_tasks: number
  waiting: number
  complete: boolean | null
  message: string | null
}

export type AutomationTask = AutomationFinding & { id: number; matching: boolean }

export type AutomationWorkspace = {
  can_manage: boolean
  integrations: Choice[]
  employees: Choice[]
  rules: AutomationRule[]
  runs: AutomationRun[]
  tasks: { data: AutomationTask[]; prev_page_url: string | null; next_page_url: string | null }
}

const path = '/api/automation'

export const automationGateway = {
  workspace: (kind: AutomationSectionKind, page: number, signal?: AbortSignal) =>
    api.get<AutomationWorkspace>(path + '?' + new URLSearchParams({ kind, page: String(page) }), { signal }),
  create: (kind: AutomationSectionKind, input: RuleInput) => api.post<{ id: number }>(path + '/rules', { kind, ...input }),
  orderStatuses: (integrationId: number, signal: AbortSignal) =>
    api.get<{ id: string; name: string }[]>(path + '/integrations/' + integrationId + '/order-statuses', { signal }),
  orderManagers: (integrationId: number, signal: AbortSignal) =>
    api.get<{ id: string; name: string }[]>(path + '/integrations/' + integrationId + '/order-managers', { signal }),
  preview: (id: number) => api.post<AutomationPreview>(path + '/rules/' + id + '/preview'),
  enable: (id: number, enabled: boolean) => api.patch(path + '/rules/' + id, { enabled }),
  run: (id: number) => api.post<AutomationRun>(path + '/rules/' + id + '/run'),
  complete: (id: number) => api.patch(path + '/tasks/' + id, { completed: true }),
}
