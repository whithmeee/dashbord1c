import type { DocumentData, DocumentKind } from './document-draft'
import { STOCK_TRANSFER } from './document-transfer'

const purchaseKind: DocumentKind = {
  key: 'receipt',
  label: 'Поступление (УПД, накладная)',
  shortLabel: 'УПД',
  direction: 'purchase',
  itemsPart: 'Товары',
  counterpartyLabel: 'Поставщик',
  organizationLabel: 'Организация-покупатель',
  usesUnits: true,
  usesWarehouse: true,
  hasItems: true,
  correction: false,
  requiresBasis: false,
  vatTotal: false,
}

const fallbackKinds: Readonly<Record<string, DocumentKind>> = {
  receipt: purchaseKind,
  [STOCK_TRANSFER]: { ...purchaseKind, key: STOCK_TRANSFER, label: 'Перемещение товаров между складами', shortLabel: 'Перемещение', organizationLabel: 'Организация' },
  invoice: {
    ...purchaseKind,
    key: 'invoice',
    label: 'Счёт на оплату от поставщика',
    shortLabel: 'Счёт',
    itemsPart: null,
    usesUnits: false,
    usesWarehouse: false,
    hasItems: false,
  },
}

export function kindOf(data: Pick<DocumentData, 'type' | 'kinds'>): DocumentKind {
  return data.kinds.find(({ key }) => key === data.type) ?? fallbackKinds[data.type] ?? purchaseKind
}
