import type { SalesReportPeriod } from './financial-sales'

export type OrderAnalyticsQuery = {
  integrationId: number
  period: SalesReportPeriod
  currencyKey: string
}

export const orderMetrics = [
  ['order_amount', 'Сумма заказов'],
  ['sales_amount', 'Продажи'],
  ['receipt_amount', 'Приходные накладные'],
  ['period_expenses', 'Расходы за период'],
  ['commission', 'Комиссия'],
  ['expected_profit', 'Ожидаемая прибыль'],
  ['realized_profit', 'Прибыль по отгрузке'],
] as const

export type OrderMetric = typeof orderMetrics[number][0] | 'manufacturer_quantity'

export type AnalyticsOrder = Record<OrderMetric, string | null> & {
  key: string
  number: string
  date: string
  department_key: string
  department: string
  manager_key: string
  manager: string
  shipment_profit_unavailable: boolean
}

export type OrderAnalytics =
  | { status: 'available'; orders: AnalyticsOrder[]; next_offset: number | null; manufacturer_available: boolean | null }
  | { status: 'unsupported' }

export function groupOrders(orders: AnalyticsOrder[], kind: 'department' | 'manager') {
  const groups = new Map<string, { key: string; label: string; orders: AnalyticsOrder[] }>()
  const keyName = `${kind}_key` as const

  for (const order of orders) {
    const key = order[keyName]
    const group = groups.get(key)
    if (group) {
      group.orders.push(order)
    } else {
      groups.set(key, { key, label: order[kind], orders: [order] })
    }
  }

  return [...groups.values()].sort((a, b) => a.label.localeCompare(b.label, 'ru'))
}

export function orderTotal(orders: AnalyticsOrder[], key: OrderMetric): number | null {
  let found = false
  let total = 0
  for (const order of orders) {
    const value = order[key]
    const missingDeduction = ['receipt_amount', 'period_expenses', 'commission', 'realized_profit'].includes(key)
      && order.shipment_profit_unavailable
    if (value === null) {
      if (key === 'sales_amount' || missingDeduction) return null
      continue
    }
    found = true
    total += Number(value)
  }
  return found ? total : null
}
