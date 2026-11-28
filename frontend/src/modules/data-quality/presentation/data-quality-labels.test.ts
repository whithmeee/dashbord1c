import { describe, expect, it } from 'vitest'
import { entityLabels, ruleLabels } from './data-quality-labels'

describe('data quality labels', () => {
  it('names every rule and the counterparty object in words a person understands', () => {
    expect(ruleLabels.invalid_inn).toBe('ИНН указан неверно')
    expect(ruleLabels.unconfirmed_inn).toContain('не подтверждён')
    expect(ruleLabels.similar_name).toBe('Похожее название')
    expect(entityLabels.Catalog_Контрагенты).toBe('Контрагент')
  })
})
