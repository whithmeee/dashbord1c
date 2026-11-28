export const severityLabels = {
  critical: 'Критическая',
  warning: 'Предупреждение',
  info: 'Информация',
} as const

export const categoryLabels = {
  tax_details: 'Реквизиты',
  duplicates: 'Дубли',
  contracts: 'Договоры',
} as const

export const ruleLabels: Readonly<Record<string, string>> = {
  missing_inn: 'Не указан ИНН',
  invalid_inn: 'ИНН указан неверно',
  unconfirmed_inn: 'ИНН не подтверждён программой 1С',
  missing_kpp: 'Не указан КПП',
  invalid_kpp: 'КПП указан неверно',
  unconfirmed_kpp: 'КПП не подтверждён программой 1С',
  duplicate_inn: 'Совпадают ИНН и КПП',
  similar_name: 'Похожее название',
  missing_contract: 'Нет активного договора',
}

export const entityLabels: Readonly<Record<string, string>> = {
  Catalog_Контрагенты: 'Контрагент',
}
