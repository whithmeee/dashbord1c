import { useEffect, useState } from 'react'
import { ApiError } from '../../../shared/api'
import { authSessionStore } from '../../auth/react/auth-runtime'
import { getOrderAnalytics } from '../adapters/http/http-order-analytics'
import type { AnalyticsOrder, OrderAnalytics, OrderAnalyticsQuery } from '../domain/order-analytics'

export function useOrderAnalytics({ integrationId, period, currencyKey }: OrderAnalyticsQuery) {
  const { from, to } = period
  const [data, setData] = useState<OrderAnalytics | 'error' | null>(null)
  const [attempt, setAttempt] = useState(0)
  const [loaded, setLoaded] = useState(0)
  const [manufacturer, setManufacturer] = useState('')

  useEffect(() => {
    if (attempt === 0) return
    const controller = new AbortController()
    async function fetchOrders() {
      const orders = new Map<string, AnalyticsOrder>()
      let offset = 0
      try {
        while (!controller.signal.aborted) {
          const result = await getOrderAnalytics({ integrationId, period: { from, to }, currencyKey }, offset, manufacturer, { signal: controller.signal })
          if (controller.signal.aborted) return
          if (result.status === 'unsupported') {
            setData(result)
            return
          }
          for (const order of result.orders) orders.set(order.key, order)
          if (result.next_offset === null) {
            setData({ ...result, orders: [...orders.values()] })
            return
          }
          offset = result.next_offset
          setLoaded(orders.size)
        }
      } catch (error: unknown) {
        if (controller.signal.aborted) return
        if (error instanceof ApiError && error.status === 401) authSessionStore.expireSession()
        setData('error')
      }
    }
    void fetchOrders()
    return () => controller.abort()
  }, [attempt, integrationId, from, to, currencyKey, manufacturer])

  function load(brand = manufacturer) {
    setManufacturer(brand.trim())
    setData(null)
    setLoaded(0)
    setAttempt((current) => current + 1)
  }

  return { data, load, loaded, manufacturer, loading: attempt !== 0 && data === null }
}
