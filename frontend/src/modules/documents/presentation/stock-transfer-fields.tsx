import type { DocumentData } from '../domain/document-draft'
import { emptyTransfer, type DocumentTransfer } from '../domain/document-transfer'
import { NO_WAREHOUSE } from '../domain/document-warehouses'
import { WarehouseField } from './document-editor-fields'

export function StockTransferFields({ data, onChange }: { data: DocumentData; onChange: (transfer: DocumentTransfer) => void }) {
  const transfer = data.transfer ?? emptyTransfer

  function select(side: 'source' | 'destination', value: string) {
    const warehouse = data.warehouses.find(({ key }) => key === value)
    onChange(side === 'source'
      ? { ...transfer, sourceKey: warehouse?.key ?? null, sourceName: warehouse?.name ?? '' }
      : { ...transfer, destinationKey: warehouse?.key ?? null, destinationName: warehouse?.name ?? '' })
  }

  return (
    <div className="document-editor-grid">
      {data.warehouses.length === 0 && <p>Сохраните и проверьте документ, чтобы загрузить список складов из 1С.</p>}
      <WarehouseField label="Склад-отправитель" value={transfer.sourceKey ?? NO_WAREHOUSE}
        warehouses={data.warehouses} onChange={(value) => select('source', value)} />
      <WarehouseField label="Склад-получатель" value={transfer.destinationKey ?? NO_WAREHOUSE}
        warehouses={data.warehouses} onChange={(value) => select('destination', value)} />
    </div>
  )
}
