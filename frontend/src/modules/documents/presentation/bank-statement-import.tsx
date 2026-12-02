import { useState, type FormEvent } from 'react'
import { Landmark } from 'lucide-react'
import { ApiError, describeError } from '../../../shared/api'
import { Dialog, DialogContent, DialogFooter } from '../../../shared/ui/dialog'
import { previewBankStatement, writeBankOperation, type BankFile, type BankMappingInput, type BankMappingLayout, type BankPreview, type BankRow, type BankWrite } from '../adapters/bank-statement-gateway'
import { BankStatementMapping } from './bank-statement-mapping'
import { BankStatementOriginal } from './bank-statement-original'
import { saveBankMapping } from './bank-statement-column-settings'
import { BankStatementTable, type BankSelection } from './bank-statement-table'
import { formatDocumentAmount } from './document-status'
import './bank-statement.css'

export function BankStatementImport({ integration }: { integration: number }) {
  const [open, setOpen] = useState(false)
  const [preview, setPreview] = useState<BankPreview>()
  const [source, setSource] = useState<BankFile>()
  const [layout, setLayout] = useState<BankMappingLayout>()
  const [mappingInput, setMappingInput] = useState<BankMappingInput>()
  const [selections, setSelections] = useState<Record<number, BankSelection>>({})
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string>()
  const [progress, setProgress] = useState<string>()
  const [reviewedVisual, setReviewedVisual] = useState(false)

  function change(row: number, update: Partial<BankSelection>) {
    setSelections((current) => ({ ...current, [row]: { ...current[row], ...update } }))
  }

  function reset() {
    setPreview(undefined)
    setSource(undefined)
    setLayout(undefined)
    setMappingInput(undefined)
    setSelections({})
    setProgress(undefined)
    setReviewedVisual(false)
    setError(undefined)
  }

  function close(next: boolean) {
    if (busy) return
    setOpen(next)
    if (!next) reset()
  }

  function load(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const values = new FormData(event.currentTarget)
    const file = values.get('file')
    if (!(file instanceof File) || !file.name) return
    const selected = { file, account: String(values.get('account') ?? '').trim() }
    setSource(selected)
    void inspect(selected)
  }

  async function inspect(selected: BankFile, options?: { header: number; input?: BankMappingInput; recognition?: string }) {
    setBusy(true)
    setError(undefined)
    try {
      const result = await previewBankStatement(integration, selected, options)
      if ('kind' in result) {
        setLayout(result)
        return
      }
      if (result.balanced && layout && options?.input) saveBankMapping(layout, options.input)
      setReviewedVisual(false)
      setPreview(result)
      setSelections(Object.fromEntries(result.rows.map((row) => [row.id, {
        party: row.parties.length === 1 ? row.parties[0].key : undefined,
      }])))
    } catch (reason) {
      setError(describeError(reason))
    } finally {
      setBusy(false)
    }
  }

  function selected(row: BankRow) {
    const selection = selections[row.id]
    return row.status === 'ready' && selection?.checked && selection.party
      && (!selection.result || (selection.result.status === 'contract' && selection.contract))
  }

  const queue = preview?.balanced && (!preview.visual || reviewedVisual) ? preview.rows.filter(selected) : []

  async function write() {
    if (!preview || busy || queue.length === 0) return
    setBusy(true)
    setError(undefined)
    try {
      for (const [index, row] of queue.entries()) {
        const { party, contract } = selections[row.id]
        if (!party) continue
        setProgress(`Проверяем операцию ${index + 1} из ${queue.length}…`)
        let result: BankWrite
        try {
          result = await writeBankOperation(integration, preview.id, row.id, party, contract, reviewedVisual)
          change(row.id, { result, error: undefined })
        } catch (reason) {
          change(row.id, { error: describeError(reason) })
          if (!(reason instanceof ApiError) || reason.status === 429 || (reason.status ?? 500) >= 500) {
            setError('Запись приостановлена. Проверьте результаты перед повторным запуском.')
            break
          }
          continue
        }
        if (result.status === 'uncertain') {
          setError('1С не подтвердила запись одной из операций. Проверьте её в 1С перед продолжением.')
          break
        }
      }
    } finally {
      setProgress(undefined)
      setBusy(false)
    }
  }

  return <>
    <button className="cabinet-button" type="button" onClick={() => close(true)}>
      <Landmark size={17} /> Загрузить банковскую выписку
    </button>
    <Dialog open={open} onOpenChange={close}>
      <DialogContent size="wide" title="Банковская выписка" description="Загрузите TXT «1С:Клиент банка», CSV, Excel, PDF или скан JPG/PNG. Выбранные операции записываются в 1С без проведения." testId="bank-statement-dialog">
        {error && <p className="documents-error" role="alert">{error}</p>}
        {progress && <p role="status">{progress}</p>}
        {source && layout?.recognition && <BankStatementOriginal file={source.file} />}
        {!preview && layout && source ? (
          <BankStatementMapping key={layout.layout_key + ':' + layout.header} layout={layout} initial={mappingInput} sourceAccount={source.account || undefined} busy={busy} onReset={reset}
            onHeader={(header) => { setMappingInput(undefined); void inspect(source, { header, recognition: layout.recognition }) }}
            onSubmit={(input) => { setMappingInput(input); void inspect(source, { header: layout.header, input, recognition: layout.recognition }) }} />
        ) : !preview ? (
          <form onSubmit={load}>
            <fieldset disabled={busy} className="bank-statement-upload">
              <label>Файл выписки<input name="file" type="file" accept=".txt,.csv,.xls,.xlsx,.pdf,.jpg,.jpeg,.png" required /></label>
              <label>Номер счёта, если его нельзя определить по файлу<input name="account" type="text" inputMode="numeric" pattern="[0-9]{20}" maxLength={20} /></label>
              <button className="cabinet-button cabinet-button-primary" type="submit">{busy ? 'Читаем выписку…' : 'Показать операции'}</button>
            </fieldset>
          </form>
        ) : <>
          <div className="bank-statement-summary">
            <strong>{preview.organization} · счёт …{preview.account.slice(-4)}</strong>
            <span>Поступления {formatDocumentAmount(preview.incoming_minor / 100)} ₽ · Списания {formatDocumentAmount(preview.outgoing_minor / 100)} ₽</span>
            <span>Входящий остаток {formatDocumentAmount(preview.opening_minor / 100)} ₽ · Исходящий {formatDocumentAmount(preview.closing_minor / 100)} ₽</span>
          </div>
          {!preview.balanced && <p className="documents-error" role="alert">Остатки не сходятся с оборотами. Проверьте исходную выписку.</p>}
          <p>Отметьте только оплаты от покупателей и поставщикам. Перед проведением проверьте настройки учёта и НДС в 1С.</p>
          {preview.visual && <label className="bank-statement-review">
            <input type="checkbox" checked={reviewedVisual} disabled={busy || !preview.balanced} onChange={(event) => setReviewedVisual(event.target.checked)} />
            Я сверил даты, суммы и реквизиты операций с исходной выпиской
          </label>}
          <BankStatementTable rows={preview.rows} selections={selections} disabled={busy || !preview.balanced || (preview.visual === true && !reviewedVisual)} onChange={change} />
          <DialogFooter>
            <button type="button" className="cabinet-button" disabled={busy} onClick={reset}>Другая выписка</button>
            {layout && !preview.balanced && <button type="button" className="cabinet-button" disabled={busy} onClick={() => setPreview(undefined)}>Уточнить колонки и остатки</button>}
            <button type="button" className="cabinet-button cabinet-button-primary" onClick={() => void write()} disabled={busy || queue.length === 0}>
              Записать выбранные{queue.length > 0 && ` (${queue.length})`}
            </button>
          </DialogFooter>
        </>}
      </DialogContent>
    </Dialog>
  </>
}
