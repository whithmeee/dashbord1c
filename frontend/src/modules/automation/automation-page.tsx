import { useEffect, useRef, useState } from 'react'
import { CalendarCheck2, ChevronRight, ClipboardCheck, Files, HandCoins, PackageCheck } from 'lucide-react'
import { AutomationSection } from './automation-section'
import './automation.css'
import './automation-controls.css'

const sections = [
  {
    id: 'receivables',
    title: 'Дебиторка',
    description: 'Правила по возрасту долга и отсутствию погашений за месяц.',
    icon: HandCoins,
  },
  {
    id: 'data_quality',
    title: 'Контроль данных',
    description: 'Задачи по неверным ИНН и дублям контрагентов в 1С.',
    icon: ClipboardCheck,
  },
  {
    id: 'unf_orders',
    title: 'Заказы в УНФ',
    description: 'Задачи по заказам без расходной накладной в выбранном статусе.',
    icon: PackageCheck,
  },
  {
    id: 'documents',
    title: 'Документы',
    description: 'Просроченная проверка первички, ошибки записи в 1С и возможные дубли загрузок.',
    icon: Files,
  },
  {
    id: 'month_close',
    title: 'Закрытие месяца',
    description: 'Критичные пункты перед датой закрытия в одной задаче.',
    icon: CalendarCheck2,
  },
] as const

type Section = (typeof sections)[number]

export function AutomationPage() {
  const [selected, setSelected] = useState<Section>()
  const page = useRef<HTMLDivElement>(null)
  const navigating = useRef(false)

  useEffect(() => {
    if (!navigating.current) return

    navigating.current = false
    page.current?.querySelector('h1')?.focus({ preventScroll: true })
    page.current?.scrollIntoView?.({ block: 'start' })
  }, [selected])

  function navigate(section?: Section) {
    navigating.current = true
    setSelected(section)
  }

  return (
    <div className="automation-page" ref={page} data-testid="automation-page">
      {selected ? (
        <AutomationSection key={selected.id} kind={selected.id} title={selected.title} onBack={() => navigate()} />
      ) : (
        <>
          <header className="automation-page-heading">
            <h1 tabIndex={-1}>Автоматизация</h1>
            <p>Выберите подраздел, чтобы настроить правила и посмотреть задачи.</p>
          </header>
          <ul className="automation-catalog" aria-label="Подразделы автоматизации">
            {sections.map((section) => (
              <li key={section.id}>
                <button type="button" className="automation-catalog-card" onClick={() => navigate(section)}>
                  <span className="automation-catalog-icon"><section.icon size={22} aria-hidden="true" /></span>
                  <span className="automation-catalog-copy">
                    <strong>{section.title}</strong>
                    <span>{section.description}</span>
                  </span>
                  <ChevronRight size={18} className="automation-catalog-arrow" aria-hidden="true" />
                </button>
              </li>
            ))}
          </ul>
        </>
      )}
    </div>
  )
}
