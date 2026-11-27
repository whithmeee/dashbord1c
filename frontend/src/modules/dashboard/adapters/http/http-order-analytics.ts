import { api, type RequestOptions } from '../../../../shared/api'
import type { OrderAnalytics, OrderAnalyticsQuery } from '../../domain/order-analytics'

export function getOrderAnalytics(query: OrderAnalyticsQuery, offset: number, brand: string, options: RequestOptions): Promise<OrderAnalytics> {
  const params = new URLSearchParams({
    integration_id: String(query.integrationId),
    from: query.period.from,
    to: query.period.to,
    currency_key: query.currencyKey,
    offset: String(offset),
  })
  if (brand) params.set('brand', brand)
  return api.get<OrderAnalytics>(`/cabinet/finance/sales/orders?${params}`, options)
}
