import { api } from '../../shared/api'

type Choice = { id: number; name: string }

export type RuleInput = {
  integration_id: number
  employee_id: number | null
  minimum_amount: number
  age: number
  time: string
  weekdays: boolean
  timezone: string
}

export type AutomationRule = RuleInput & {
  id: number
  next_run_at: string | null
  assign_to_owner: boolean
  integration: Choice
  employee: Choice | null
}

export type DebtMatch = {
  counterparty_key: string
  counterparty: string
  amount: number
  age: number
  open_url: string | null
}

export type AutomationPreview = {
  total: number
  complete: boolean
  items: DebtMatch[]
}

type RunStatus = 'queued' | 'succeeded' | 'failed' | 'skipped'

export type AutomationRun = {
  id: number
  automation_rule_id: number
  status: RunStatus
  scheduled_at: string
  matches: number
  created_tasks: number
  complete: boolean | null
  message: string | null
}

export type AutomationTask = DebtMatch & { id: number; matching: boolean }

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
  workspace: (page: number, signal?: AbortSignal) =>
    api.get<AutomationWorkspace>(path + '?page=' + page, { signal }),
  create: (input: RuleInput) => api.post<{ id: number }>(path + '/rules', input),
  preview: (id: number) => api.post<AutomationPreview>(path + '/rules/' + id + '/preview'),
  enable: (id: number, enabled: boolean) => api.patch(path + '/rules/' + id, { enabled }),
  run: (id: number) => api.post<AutomationRun>(path + '/rules/' + id + '/run'),
  complete: (id: number) => api.patch(path + '/tasks/' + id, { completed: true }),
}
