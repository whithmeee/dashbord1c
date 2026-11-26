import { Bar, Line } from 'react-chartjs-2'
import type { ReportPoint } from '../../domain/dashboard-report'
import { formatAxisMoney } from '../reports/money-format'
import {
  activePointCrosshairPlugin,
  useReportChart,
} from './chart-presentation'
import './report-charts.css'

type ReportChartProps = { points: ReportPoint[] }

const amountAxis = {
  beginAtZero: true,
  ticks: {
    callback: (value: string | number) => formatAxisMoney(Number(value)),
  },
}

export function RevenueChart({ points }: ReportChartProps) {
  const chart = useReportChart(points)
  const dark = chart.theme === 'dark'
  const lineColor = dark ? '#6ba7f5' : '#0071e3'
  return (
    <div className="dashboard-chart" data-testid="revenue-chart">
      <Line
        role="img"
        aria-label="Выручка по месяцам в рублях"
        options={{
          ...chart.options,
          scales: {
            x: { ...chart.options.scales.x, grid: { display: false } },
            y: { ...chart.options.scales.y, ...amountAxis, ticks: { ...chart.options.scales.y.ticks, ...amountAxis.ticks } },
          },
        }}
        plugins={[activePointCrosshairPlugin]}
        data={{
          labels: chart.labels,
          datasets: [
            {
              label: 'Выручка',
              data: chart.values,
              borderColor: lineColor,
              backgroundColor: dark ? 'rgba(107, 167, 245, 0.14)' : 'rgba(0, 113, 227, 0.08)',
              fill: true,
              tension: 0.3,
              pointRadius: 4,
              pointHoverRadius: 6,
              pointHoverBorderWidth: 2,
              pointHoverBackgroundColor: dark ? '#222428' : '#ffffff',
              pointBackgroundColor: lineColor,
              borderWidth: 2.5,
            },
          ],
        }}
      />
    </div>
  )
}

export function DebtorsChart({ points }: ReportChartProps) {
  const chart = useReportChart(points)
  return (
    <div
      className="dashboard-chart dashboard-chart-debtors"
      data-testid="debtors-chart"
    >
      <Bar
        role="img"
        aria-label="Пять крупнейших должников, долг в рублях"
        options={{
          ...chart.options,
          indexAxis: 'y',
          scales: {
            x: { ...chart.options.scales.x, ...amountAxis, ticks: { ...chart.options.scales.x.ticks, ...amountAxis.ticks } },
            y: { ...chart.options.scales.y, grid: { display: false } },
          },
        }}
        data={{
          labels: chart.labels,
          datasets: [
            {
              label: 'Задолженность',
              data: chart.values,
              backgroundColor: [
                '#005bb5',
                '#1267bd',
                '#2875c5',
                '#3d82cd',
                '#528fd5',
              ],
              borderRadius: 6,
              barThickness: 24,
            },
          ],
        }}
      />
    </div>
  )
}
