import { api } from '../../../shared/api'

export type BankChoice = { key: string; name: string; details?: string }

export type BankRow = {
  id: number
  date: string
  number: string
  direction: 'incoming' | 'outgoing'
  amount_minor: number
  counterparty: string
  inn: string
  purpose: string
  parties: BankChoice[]
  status: 'ready' | 'manual' | 'duplicate' | 'uncertain' | 'no_party' | 'unsupported'
}

export type BankPreview = {
  id: string
  account: string
  organization: string
  balanced: boolean
  opening_minor: number
  closing_minor: number
  incoming_minor: number
  outgoing_minor: number
  rows: BankRow[]
}

export type BankWrite = { status: 'written' | 'duplicate' | 'uncertain' | 'contract'; number?: string; contracts?: BankChoice[] }

export function previewBankStatement(integration: number, file: File, account: string): Promise<BankPreview> {
  const form = new FormData()
  form.set('integration_id', String(integration))
  form.set('file', file)
  if (account) form.set('account', account)
  return api.postForm<BankPreview>('/api/bank-statements/preview', form)
}

export function writeBankOperation(integration: number, preview: string, row: number, party: string, contract?: string): Promise<BankWrite> {
  return api.post<BankWrite>(`/api/bank-statements/${preview}/write`, { integration_id: integration, row, party, contract })
}
