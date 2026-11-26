import { createContext, useContext, type ComponentProps, type CSSProperties } from 'react'
import { ResponsiveContainer, Tooltip, type TooltipContentProps } from 'recharts'
import './chart.css'

export type ChartConfig = Record<string, { label: string; color: string }>

const chartContext = createContext<ChartConfig>({})
const initialDimension = { width: 320, height: 184 }

export function ChartContainer({ config, children, style, ...props }: Omit<ComponentProps<'div'>, 'children'> & {
  config: ChartConfig
  children: ComponentProps<typeof ResponsiveContainer>['children']
}) {
  const theme = Object.fromEntries(Object.entries(config).map(([key, entry]) => [`--color-${key}`, entry.color]))

  return (
    <chartContext.Provider value={config}>
      <div {...props} data-slot="chart" style={{ ...theme, ...style } as CSSProperties}>
        <ResponsiveContainer width="100%" height="100%" initialDimension={initialDimension}>
          {children}
        </ResponsiveContainer>
      </div>
    </chartContext.Provider>
  )
}

export const ChartTooltip = Tooltip

export function ChartTooltipContent({ active, payload, label, formatValue }: TooltipContentProps & {
  formatValue(value: number): string
}) {
  const config = useContext(chartContext)
  const item = payload?.[0]
  if (!active || typeof item?.value !== 'number') return null

  const series = config[String(item.dataKey)]
  const heading = item.payload?.label ?? label

  return (
    <div className="ui-chart-tooltip">
      {heading && <strong>{heading}</strong>}
      <div className="ui-chart-tooltip-row">
        <span className="ui-chart-tooltip-marker" style={{ background: series?.color }} />
        <span>{series?.label ?? item.name}</span>
        <b>{formatValue(item.value)}</b>
      </div>
    </div>
  )
}
