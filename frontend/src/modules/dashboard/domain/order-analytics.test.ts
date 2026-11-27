import { describe, expect, it } from 'vitest'
import { groupOrders, orderTotal, type AnalyticsOrder } from './order-analytics'

function order(changes: Partial<AnalyticsOrder> = {}): AnalyticsOrder {
  return {
    key: 'order-1',
    date: '2026-10-01',
    number: '001',
    department_key: 'north',
    department: 'Север',
    manager_key: 'manager-a',
    manager: 'Анна',
    order_amount: '1000.00',
    sales_amount: '0.00',
    receipt_amount: null,
    period_expenses: null,
    commission: null,
    manufacturer_quantity: null,
    expected_profit: '1000.00',
    realized_profit: null,
    shipment_profit_unavailable: false,
    ...changes,
  }
}

describe('аналитика заказов УНФ', () => {
  it('показывает менеджеров по заказам выбранного подразделения', () => {
    const departments = groupOrders([
      order(),
      order({ key: 'order-2', department_key: 'south', department: 'Юг', manager_key: 'manager-b', manager: 'Борис' }),
    ], 'department')

    expect(groupOrders(departments[0].orders, 'manager').map((group) => group.label)).toEqual(['Анна'])
  })

  it('показывает ожидаемую прибыль и не выдаёт частичный результат по отгрузке за полный', () => {
    const orders = [
      order(),
      order({ key: 'order-2', expected_profit: null, realized_profit: '250.00', sales_amount: '1000.00' }),
      order({ key: 'order-3', expected_profit: null, shipment_profit_unavailable: true, sales_amount: '800.00' }),
    ]

    expect(orderTotal(orders, 'expected_profit')).toBe(1000)
    expect(orderTotal(orders, 'sales_amount')).toBe(1800)
    expect(orderTotal(orders, 'realized_profit')).toBeNull()
  })
})
