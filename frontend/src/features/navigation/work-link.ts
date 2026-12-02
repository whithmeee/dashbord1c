export type WorkLink =
  | { section: 'documents'; integrationId: number; documentId: number }
  | { section: 'month-close'; integrationId: number; month: string; check: string }
  | { section: 'receivables'; integrationId: number; month: string }
  | { section: 'dashboards'; integrationId: number; period: { from: string; to: string }; currencyKey?: string }

export function readWorkLink(search: string): WorkLink | undefined {
  const query = new URLSearchParams(search)
  const integrationId = Number(query.get('integration_id'))
  if (!Number.isSafeInteger(integrationId) || integrationId < 1) return

  const section = query.get('section')
  if (section === 'documents') {
    const documentId = Number(query.get('document_id'))
    if (Number.isSafeInteger(documentId) && documentId > 0) return { section, integrationId, documentId }
  }

  if (section === 'receivables') {
    const month = query.get('month') ?? ''
    if (/^\d{4}-(0[1-9]|1[0-2])$/.test(month)) return { section, integrationId, month }
  }
  if (section === 'dashboards') {
    const from = query.get('from') ?? ''
    const to = query.get('to') ?? ''
    const day = /^\d{4}-\d{2}-\d{2}$/
    const currencyKey = query.get('currency_key') ?? ''
    if (day.test(from) && day.test(to) && from <= to) {
      return { section, integrationId, period: { from, to }, ...(/^[a-z0-9._-]{1,64}$/i.test(currencyKey) ? { currencyKey } : {}) }
    }
  }
  if (section === 'month-close') {
    const month = query.get('month') ?? ''
    const check = query.get('check') ?? ''
    if (/^\d{4}-(0[1-9]|1[0-2])$/.test(month) && /^[a-z_]+$/.test(check)) {
      return { section, integrationId, month, check }
    }
  }
}
