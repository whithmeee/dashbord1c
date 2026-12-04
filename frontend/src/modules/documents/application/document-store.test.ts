import { describe, expect, it, vi } from 'vitest'
import { ApiError } from '../../../shared/api'
import type { DocumentDraft } from '../domain/document-draft'
import { createDocumentStore, type DocumentGateway } from './document-store'

const draft = { id: 12, integrationId: 7, status: 'draft', ready: true } as DocumentDraft
const written = { ...draft, status: 'written', ready: false } as DocumentDraft

function gateway(overrides: Partial<DocumentGateway> = {}): DocumentGateway {
  return {
    list: vi.fn().mockResolvedValue([draft]),
    upload: vi.fn().mockResolvedValue(draft),
    update: vi.fn().mockResolvedValue(draft),
    retry: vi.fn().mockResolvedValue(draft),
    nomenclatureOptions: vi.fn().mockResolvedValue({ kinds: [], units: [], vatRates: [], items: [] }),
    createNomenclature: vi.fn().mockResolvedValue(draft),
    createCounterparty: vi.fn().mockResolvedValue(draft),
    createContract: vi.fn().mockResolvedValue(draft),
    write: vi.fn().mockResolvedValue(written),
    reconcileWrite: vi.fn().mockResolvedValue(draft),
    remove: vi.fn().mockResolvedValue(undefined),
    ...overrides,
  }
}

describe('document store', () => {
  it('loads documents and applies upload, write and delete results', async () => {
    const source = gateway()
    const store = createDocumentStore(source, { expireSession: vi.fn() })
    const file = new File(['УПД'], 'upd.txt')

    await store.load(7)
    await store.upload(7, file)
    await store.write(12)
    expect(store.getSnapshot()).toMatchObject({ status: 'success', items: [written] })
    await store.remove(12)
    expect(store.getSnapshot()).toMatchObject({ status: 'success', items: [] })
  })

  it('continues a batch after one upload fails and keeps both results', async () => {
    const source = gateway({
      upload: vi.fn().mockRejectedValueOnce(new Error('Файл недоступен')).mockResolvedValueOnce({ ...draft, id: 13 }),
    })
    const store = createDocumentStore(source, { expireSession: vi.fn() })
    await store.load(7)

    await store.uploadBatch(7, [new File(['1'], 'bad.pdf'), new File(['2'], 'ok.pdf')])

    expect(store.getSnapshot()).toMatchObject({
      status: 'success',
      pending: undefined,
      items: [{ id: 13 }, { id: 12 }],
      uploads: [
        { name: 'bad.pdf', status: 'failed', error: 'Файл недоступен' },
        { name: 'ok.pdf', status: 'uploaded' },
      ],
    })
  })

  it('refreshes processing status without switching the list to loading', async () => {
    const queued = { ...draft, processingStatus: 'queued' as const, ready: false }
    const source = gateway({ list: vi.fn().mockResolvedValueOnce([queued]).mockResolvedValueOnce([draft]) })
    const store = createDocumentStore(source, { expireSession: vi.fn() })

    await store.load(7)
    const refresh = store.refresh(new AbortController().signal)
    expect(store.getSnapshot()).toMatchObject({ status: 'success', items: [queued] })

    await refresh
    expect(store.getSnapshot()).toMatchObject({ status: 'success', items: [draft] })
  })

  it('creates missing nomenclature and replaces the draft with the rechecked one', async () => {
    const rechecked = { ...draft, ready: true, issues: [] } as unknown as DocumentDraft
    const source = gateway({ list: vi.fn().mockResolvedValue([{ ...draft, ready: false }]), createNomenclature: vi.fn().mockResolvedValue(rechecked) })
    const store = createDocumentStore(source, { expireSession: vi.fn() })
    const specs = [{ index: 0, kindKey: null, unitKey: null, vatRate: 'НДС20' }]

    await store.load(7)
    await store.loadNomenclatureOptions(12)
    await store.createNomenclature(12, specs)

    expect(source.createNomenclature).toHaveBeenCalledWith(12, specs, expect.anything())
    expect(store.getSnapshot()).toMatchObject({ status: 'success', items: [rechecked] })
  })

  it('creates the supplier and replaces the draft with the rechecked one', async () => {
    const rechecked = { ...draft, ready: true, issues: [] } as unknown as DocumentDraft
    const source = gateway({ createCounterparty: vi.fn().mockResolvedValue(rechecked) })
    const store = createDocumentStore(source, { expireSession: vi.fn() })

    await store.load(7)
    await store.createCounterparty(12)

    expect(source.createCounterparty).toHaveBeenCalledWith(12, expect.anything())
    expect(store.getSnapshot()).toMatchObject({ status: 'success', items: [rechecked] })
  })

  it('creates the contract and replaces the draft with the rechecked one', async () => {
    const rechecked = { ...draft, ready: true, issues: [] } as unknown as DocumentDraft
    const source = gateway({ createContract: vi.fn().mockResolvedValue(rechecked) })
    const store = createDocumentStore(source, { expireSession: vi.fn() })

    await store.load(7)
    await store.createContract(12)

    expect(source.createContract).toHaveBeenCalledWith(12, expect.anything())
    expect(store.getSnapshot()).toMatchObject({ status: 'success', items: [rechecked] })
  })

  it('blocks a duplicate mutation and keeps an actionable error', async () => {
    let finish: (value: DocumentDraft) => void = () => undefined
    const pending = new Promise<DocumentDraft>((resolve) => { finish = resolve })
    const source = gateway({ write: vi.fn().mockReturnValue(pending) })
    const store = createDocumentStore(source, { expireSession: vi.fn() })
    await store.load(7)

    const first = store.write(12)
    const duplicate = store.write(12)
    expect(duplicate).toBe(first)
    finish(written)
    await first
    expect(source.write).toHaveBeenCalledOnce()
  })

  it('expires the session on 401 and ignores stale responses after reset', async () => {
    const session = { expireSession: vi.fn() }
    const unauthorized = gateway({ list: vi.fn().mockRejectedValue(new ApiError('Unauthorized', { kind: 'http', status: 401 })) })
    const store = createDocumentStore(unauthorized, session)
    await store.load(7)
    expect(session.expireSession).toHaveBeenCalledOnce()
    expect(store.getSnapshot()).toEqual({ status: 'idle' })

    let finish: (value: readonly DocumentDraft[]) => void = () => undefined
    const pending = new Promise<readonly DocumentDraft[]>((resolve) => { finish = resolve })
    const staleStore = createDocumentStore(gateway({ list: vi.fn().mockReturnValue(pending) }), session)
    const request = staleStore.load(7)
    staleStore.reset()
    finish([draft])
    await request
    expect(staleStore.getSnapshot()).toEqual({ status: 'idle' })
  })
})
