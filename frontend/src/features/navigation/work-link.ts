type WorkLink =
  | { section: 'documents'; integrationId: number; documentId: number }
  | { section: 'month-close'; integrationId: number; month: string; check: string }

export function readWorkLink(search: string): WorkLink | undefined {
  const query = new URLSearchParams(search)
  const integrationId = Number(query.get('integration_id'))
  if (!Number.isSafeInteger(integrationId) || integrationId < 1) return

  const section = query.get('section')
  if (section === 'documents') {
    const documentId = Number(query.get('document_id'))
    if (Number.isSafeInteger(documentId) && documentId > 0) return { section, integrationId, documentId }
  }

  if (section === 'month-close') {
    const month = query.get('month') ?? ''
    const check = query.get('check') ?? ''
    if (/^\d{4}-(0[1-9]|1[0-2])$/.test(month) && /^[a-z_]+$/.test(check)) {
      return { section, integrationId, month, check }
    }
  }
}
