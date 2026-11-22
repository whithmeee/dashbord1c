import type { DocumentData, WarehouseChoice } from './document-draft'

export const NO_WAREHOUSE = 'none'

export type WarehouseOption = {
  readonly value: string
  readonly label: string
}

export function warehouseOptions(warehouses: readonly WarehouseChoice[]): readonly WarehouseOption[] {
  return [
    { value: NO_WAREHOUSE, label: 'Не выбран' },
    ...warehouses.map(({ key, name }) => ({ value: key, label: name })),
  ]
}

export function assignWarehouse(data: DocumentData, itemIndex: number | null, value: string): DocumentData {
  const selected = data.warehouses.find(({ key }) => key === value)
  const warehouseKey = selected?.key ?? null
  const warehouseName = selected?.name ?? null

  if (itemIndex === null) {
    return { ...data, warehouseKey, warehouseName }
  }

  return {
    ...data,
    items: data.items.map((item, index) => index === itemIndex
      ? { ...item, warehouseKey, warehouseName }
      : item),
  }
}
