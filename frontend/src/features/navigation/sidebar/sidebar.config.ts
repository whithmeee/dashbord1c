import {
  Bot,
  CalendarCheck2,
  ChartNoAxesColumn,
  ClipboardCheck,
  Files,
  HandCoins,
  House,
  MessagesSquare,
  ReceiptText,
  ShieldCheck,
  Zap,
} from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import type { SectionKey } from '../../../modules/auth/domain/section-access'

type SidebarSection = {
  id: string
  label: string
  screenLabel?: string
  icon: LucideIcon
  ai?: boolean
  section?: SectionKey
}

export const sidebarSections = [
  { id: 'cabinet', label: 'Мой кабинет', screenLabel: undefined, icon: House, ai: false },
  { id: 'chat', label: 'Ассистент', screenLabel: undefined, icon: MessagesSquare, ai: true, section: 'chat' },
  { id: 'dashboards', label: 'Аналитика', screenLabel: undefined, icon: ChartNoAxesColumn, ai: true, section: 'finance' },
  { id: 'data-quality', label: 'Контроль данных', screenLabel: undefined, icon: ClipboardCheck, ai: false, section: 'data_quality' },
  { id: 'documents', label: 'Документы', screenLabel: undefined, icon: Files, ai: true, section: 'documents' },
  { id: 'month-close', label: 'Закрытие месяца', screenLabel: 'Помощник закрытия месяца', icon: CalendarCheck2, ai: false, section: 'month_close' },
  { id: 'receivables', label: 'Дебиторка', screenLabel: 'Контроль дебиторки', icon: HandCoins, ai: false, section: 'receivables' },
  { id: 'payables', label: 'Кредиторка', screenLabel: 'Контроль кредиторки', icon: ReceiptText, ai: false, section: 'payables' },
  { id: 'automation', label: 'Автоматизация', screenLabel: undefined, icon: Zap, ai: true, section: 'automation' },
  { id: 'agents', label: 'Агенты', screenLabel: 'Агенты ИИ', icon: Bot, ai: true, section: 'agents' },
  { id: 'security', label: 'Безопасность', screenLabel: undefined, icon: ShieldCheck, ai: false },
] as const satisfies readonly SidebarSection[]

export type SidebarSectionId = (typeof sidebarSections)[number]['id']

export const demoSidebarConnection = {
  name: '1С:Бухгалтерия',
  connected: true,
}
