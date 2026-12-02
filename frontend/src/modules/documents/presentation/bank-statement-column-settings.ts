import type { BankAmountMode, BankColumnMap, BankMappingInput, BankMappingLayout } from '../adapters/bank-statement-gateway'

const modes = new Set(['split', 'direction', 'signed'])

function cacheKey(layout: BankMappingLayout): string {
  return `osminog:bank-columns:${layout.layout_key}`
}

export function initialBankMapping(layout: BankMappingLayout): { mode: BankAmountMode; mapping: BankColumnMap } {
  const { suggestions } = layout
  const mode = suggestions.incoming !== undefined && suggestions.outgoing !== undefined ? 'split' : suggestions.direction !== undefined ? 'direction' : 'signed'
  const fallback = { mode, mapping: suggestions } as const
  try {
    const saved = JSON.parse(localStorage.getItem(cacheKey(layout)) ?? 'null')
    if (!saved || !modes.has(saved.mode) || !saved.mapping || typeof saved.mapping !== 'object') return fallback
    const mapping = Object.fromEntries(Object.entries(saved.mapping).filter(([, index]) =>
      typeof index === 'number' && Number.isInteger(index) && index >= 0 && index < layout.headers.length,
    ))
    return { mode: saved.mode, mapping }
  } catch {
    return fallback
  }
}

export function saveBankMapping(layout: BankMappingLayout, input: BankMappingInput) {
  try {
    localStorage.setItem(cacheKey(layout), JSON.stringify({ mode: input.mode, mapping: input.mapping }))
  } catch {
    return
  }
}
