import { useId } from 'react'
import { useReducedMotion } from 'motion/react'
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Text, XAxis, YAxis } from 'recharts'
import { ChartContainer, ChartTooltip, ChartTooltipContent } from '../../../../shared/ui/chart'
import type { ReportPoint } from '../../domain/dashboard-report'
import { formatAxisMoney } from '../reports/money-format'
import { getRevenueAreaAnimation } from './recharts-revenue-chart-config'

export type AnalyticsChartVariant = 'area' | 'bar' | 'ranked'

type AnalyticsChartProps = {
  points: ReportPoint[]
  variant: AnalyticsChartVariant
  title: string
  series: { label: string; color: string; format(value: number): string; whole?: boolean }
}

const tick = { fontSize: 11, fill: 'var(--app-muted)' }
const seriesColor = 'var(--color-amount)'
const axes = { axisLine: false, tickLine: false, tick, tickMargin: 7 }
const chartInsets = { top: 8, right: 12, bottom: 0, left: 0 }
const grid = { stroke: 'var(--app-border)', strokeDasharray: '3 4' }

export function AnalyticsChart({ points, variant, title, series }: AnalyticsChartProps) {
  const id = useId()
  const gradientId = `analytics-area-${id.replaceAll(':', '')}`
  const animation = getRevenueAreaAnimation(Boolean(useReducedMotion()))
  if (points.length === 0) {
    return <div className="analytics-chart-empty">Нет данных за период</div>
  }

  const tooltip = <ChartTooltip
    isAnimationActive={animation.isAnimationActive}
    content={(props) => <ChartTooltipContent {...props} formatValue={series.format} />}
    cursor={variant === 'area' ? { stroke: 'var(--app-border)' } : { fill: 'var(--app-soft)' }}
  />
  const config = { amount: { label: series.label, color: series.color } }
  const valueAxis = { ...axes, allowDecimals: !series.whole, tickFormatter: formatAxisMoney }
  const monthAxis = <XAxis {...axes} dataKey="label" tickMargin={8} minTickGap={12} />
  const amountAxis = <YAxis {...valueAxis} width={46} tickCount={4} />

  if (variant === 'ranked') {
    return (
      <ChartContainer className="analytics-chart" config={config} role="group" aria-label={title}>
        <BarChart accessibilityLayer title={title} layout="vertical" data={points} margin={chartInsets}>
          <CartesianGrid {...grid} horizontal={false} />
          <XAxis {...valueAxis} type="number" tickCount={3} />
          <YAxis {...axes} type="category" dataKey="label" tick={<RankedAxisLabel />} width={120} interval={0} />
          {tooltip}
          <Bar dataKey="amount" fill={seriesColor} radius={4} maxBarSize={14} {...animation} />
        </BarChart>
      </ChartContainer>
    )
  }

  return (
    <ChartContainer className="analytics-chart" config={config} role="group" aria-label={title}>
      {variant === 'area' ? (
        <AreaChart accessibilityLayer title={title} data={points} margin={chartInsets}>
          <defs>
            <linearGradient id={gradientId} x1="0" x2="0" y1="0" y2="1">
              <stop offset="0%" stopColor={seriesColor} stopOpacity={0.24} />
              <stop offset="100%" stopColor={seriesColor} stopOpacity={0.02} />
            </linearGradient>
          </defs>
          <CartesianGrid {...grid} vertical={false} />
          {monthAxis}
          {amountAxis}
          {tooltip}
          <Area
            type="monotone"
            dataKey="amount"
            stroke={seriesColor}
            strokeWidth={2}
            fill={`url(#${gradientId})`}
            dot={{ r: 2.5, fill: seriesColor, strokeWidth: 0 }}
            {...animation}
          />
        </AreaChart>
      ) : (
        <BarChart accessibilityLayer title={title} data={points} margin={chartInsets}>
          <CartesianGrid {...grid} vertical={false} />
          {monthAxis}
          {amountAxis}
          {tooltip}
          <Bar dataKey="amount" fill={seriesColor} radius={[4, 4, 0, 0]} maxBarSize={32} {...animation} />
        </BarChart>
      )}
    </ChartContainer>
  )
}

function RankedAxisLabel({ x, y, payload }: { x?: number; y?: number; payload?: { value: string } }) {
  return (
    <Text
      x={x}
      y={y}
      className="recharts-cartesian-axis-tick-value"
      fill={tick.fill}
      style={{ fontSize: tick.fontSize }}
      textAnchor="end"
      verticalAnchor="middle"
      width={110}
      maxLines={1}
    >
      {payload?.value}
    </Text>
  )
}
