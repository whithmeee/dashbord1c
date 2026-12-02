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
  visual?: boolean
  opening_minor: number
  closing_minor: number
  incoming_minor: number
  outgoing_minor: number
  rows: BankRow[]
}

export type BankWrite = { status: 'written' | 'duplicate' | 'uncertain' | 'contract'; number?: string; contracts?: BankChoice[] }

export type BankColumn = 'date' | 'number' | 'inn' | 'party_account' | 'party_name' | 'purpose' | 'own_account' | 'amount' | 'direction' | 'incoming' | 'outgoing'
export type BankAmountMode = 'split' | 'direction' | 'signed'
export type BankColumnMap = Partial<Record<BankColumn, number>>
export type BankMappingLayout = {
  kind: 'mapping'
  headers: string[]
  header: number
  header_options: { row: number; label: string }[]
  layout_key: string
  suggestions: BankColumnMap
  recognition?: string
  account_hint?: string | null
}
export type BankMappingInput = { mode: BankAmountMode; mapping: BankColumnMap; opening: string; closing: string; account?: string }
export type BankFile = { file: File; account: string }

export function previewBankStatement(
  integration: number,
  { file, account }: BankFile,
  options?: { header: number; input?: BankMappingInput; recognition?: string },
): Promise<BankPreview | BankMappingLayout> {
  const form = new FormData()
  form.set('integration_id', String(integration))
  if (options?.recognition) form.set('recognition', options.recognition)
  else form.set('file', file)
  const accountNumber = options?.input?.account ?? account
  if (accountNumber) form.set('account', accountNumber)
  if (options) form.set('header', String(options.header))
  if (options?.input) {
    const { mode, opening, closing, mapping } = options.input
    form.set('mode', mode)
    form.set('opening', opening)
    form.set('closing', closing)
    for (const [field, column] of Object.entries(mapping)) {
      if (column !== undefined) form.set(`mapping[${field}]`, String(column))
    }
  }
  return api.postForm<BankPreview | BankMappingLayout>('/api/bank-statements/preview', form)
}

export function writeBankOperation(integration: number, preview: string, row: number, party: string, contract?: string, reviewedVisual = false): Promise<BankWrite> {
  return api.post<BankWrite>(`/api/bank-statements/${preview}/write`, { integration_id: integration, row, party, contract, reviewed_visual: reviewedVisual })
}
