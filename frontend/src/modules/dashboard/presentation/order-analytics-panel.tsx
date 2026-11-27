import { useState } from 'react'
import type { SalesReport } from '../domain/financial-sales'
import { groupOrders, orderMetrics, orderTotal, type AnalyticsOrder, type OrderAnalyticsQuery, type OrderMetric } from '../domain/order-analytics'
import { useOrderAnalytics } from '../react/use-order-analytics'
import './order-analytics.css'

const money = new Intl.NumberFormat('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const quantity = new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 3 })
const pageSize = 25
type Column = readonly [metric: OrderMetric, label: string]

export function OrderAnalyticsPanel({ report }: { report: SalesReport }) {
  const { integrationId, period, money: reportMoney } = report
  if (!period || !reportMoney.currencyKey) return null
  const query = { integrationId, period, currencyKey: reportMoney.currencyKey }

  return <OrderAnalyticsRequest key={JSON.stringify(query)} query={query} currency={reportMoney.currency ?? ''} />
}

function OrderAnalyticsRequest({ query, currency }: { query: OrderAnalyticsQuery; currency: string }) {
  const { data, load, loaded, manufacturer, loading } = useOrderAnalytics(query)
  const [brand, setBrand] = useState('')
  const report = data === 'error' ? null : data

  return (
    <section className="dashboard-report order-analytics" aria-labelledby="order-analytics-heading" aria-busy={loading}>
      <h2 id="order-analytics-heading">Подразделения и менеджеры</h2>
      {report?.status !== 'unsupported' && (
        <form className="order-analytics-filters" onSubmit={(event) => {
          event.preventDefault()
          load(brand)
        }}>
          <label>
            Производитель (необязательно)
            <input value={brand} maxLength={80} placeholder="Например, Merida" onChange={(event) => setBrand(event.target.value)} />
          </label>
          <button type="submit" className="dashboard-refresh" disabled={loading}>Загрузить продажи и прибыль по заказам УНФ</button>
        </form>
      )}
      {loading && <p role="status">{loaded === 0 ? 'Загружаем заказы из 1С…' : `Загружено заказов из 1С — ${loaded}. Загрузка продолжается…`}</p>}
      {data === 'error' && (
        <div>
          <p role="status">Не удалось загрузить заказы из 1С.</p>
          <button type="button" className="dashboard-refresh" onClick={() => load()}>Повторить</button>
        </div>
      )}
      {report?.status === 'unsupported' && <p>Требуется публикация заказов покупателей, расходных накладных и справочников УНФ в OData.</p>}
      {report?.status === 'available' && report.manufacturer_available === false && <p>В 1С нет однозначного соответствия для производителя «{manufacturer}».</p>}
      {report?.status === 'available' && (report.orders.length === 0
        ? <p>За выбранный период нет заказов в этой валюте.</p>
        : <OrderAnalyticsResults orders={report.orders} currency={currency} manufacturer={report.manufacturer_available ? manufacturer : ''} />)}
    </section>
  )
}

export function OrderAnalyticsResults({ orders, currency, manufacturer }: { orders: AnalyticsOrder[]; currency: string; manufacturer: string }) {
  const columns: readonly Column[] = manufacturer ? [...orderMetrics, ['manufacturer_quantity', `${manufacturer}, количество`]] : orderMetrics
  const departments = groupOrders(orders, 'department')
  const [departmentKey, setDepartmentKey] = useState(departments[0]?.key ?? '')
  const [managerKey, setManagerKey] = useState('')
  const [page, setPage] = useState(0)
  const department = departments.find(({ key }) => key === departmentKey)
  const managers = groupOrders(department?.orders ?? [], 'manager')
  const selectedOrders = managerKey === ''
    ? department?.orders ?? []
    : managers.find(({ key }) => key === managerKey)?.orders ?? []
  const pages = Math.ceil(selectedOrders.length / pageSize)

  return (
    <>
      <p>Период определяется датой заказа. Продажи показаны по проведённым расходным накладным. {currency}</p>
      <div className="order-analytics-filters">
        <label>
          Подразделение
          <select value={departmentKey} onChange={(event) => {
            setDepartmentKey(event.target.value)
            setManagerKey('')
            setPage(0)
          }}>
            {departments.map(({ key, label }) => <option key={key} value={key}>{label}</option>)}
          </select>
        </label>
        <label>
          Менеджер
          <select value={managerKey} onChange={(event) => {
            setManagerKey(event.target.value)
            setPage(0)
          }}>
            <option value="">Все менеджеры</option>
            {managers.map(({ key, label }) => <option key={key} value={key}>{label}</option>)}
          </select>
        </label>
      </div>
      {selectedOrders.some((order) => order.shipment_profit_unavailable) && <p>Для части заказов сумма вычета недоступна в валюте отчёта. Прибыль по ним не рассчитана.</p>}
      <div className="order-analytics-scroll" tabIndex={0} role="region" aria-label="Итоги по менеджерам">
        <table>
          <caption>Итоги по менеджерам</caption>
          <thead><MetricHead description="Менеджер" columns={columns} /></thead>
          <tbody>
            {managers.map(({ key, label, orders: managerOrders }) => (
              <tr key={key}>
                <th scope="row">{label}</th>
                {columns.map(([metric]) => <td key={metric}>{format(orderTotal(managerOrders, metric), metric)}</td>)}
              </tr>
            ))}
          </tbody>
          {department && (
            <tfoot>
              <tr>
                <th scope="row">Всего по подразделению</th>
                {columns.map(([metric]) => <td key={metric}>{format(orderTotal(department.orders, metric), metric)}</td>)}
              </tr>
            </tfoot>
          )}
        </table>
      </div>
      <div className="order-analytics-scroll" tabIndex={0} role="region" aria-label="Заказы покупателей">
        <table>
          <caption>Заказы покупателей</caption>
          <thead><MetricHead description="Заказ" columns={columns} /></thead>
          <tbody>
            {selectedOrders.slice(page * pageSize, (page + 1) * pageSize).map((order) => (
              <tr key={order.key}>
                <th scope="row">
                  {order.number}
                  <span className="order-analytics-date">{order.date.split('-').reverse().join('.')}</span>
                  {managerKey === '' && <span className="order-analytics-date">{order.manager}</span>}
                </th>
                {columns.map(([metric]) => <td key={metric}>{format(order[metric], metric)}</td>)}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {pages > 1 && (
        <div className="order-analytics-pagination">
          <button type="button" className="dashboard-refresh" disabled={page === 0} onClick={() => setPage(page - 1)}>Назад</button>
          <span>{page + 1} из {pages}</span>
          <button type="button" className="dashboard-refresh" disabled={page + 1 === pages} onClick={() => setPage(page + 1)}>Далее</button>
        </div>
      )}
    </>
  )
}

function MetricHead({ description, columns }: { description: string; columns: readonly Column[] }) {
  return <tr><th scope="col">{description}</th>{columns.map(([key, label]) => <th scope="col" key={key}>{label}</th>)}</tr>
}

function format(value: number | string | null, metric: OrderMetric) {
  return value === null ? '—' : (metric === 'manufacturer_quantity' ? quantity : money).format(Number(value))
}
