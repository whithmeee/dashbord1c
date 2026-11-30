import { useState } from 'react'
import { CalendarCheck2, ChevronRight, ClipboardCheck, Files, HandCoins, PackageCheck } from 'lucide-react'
import { AutomationSection } from './automation-section'
import './automation.css'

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
    description: 'Задачи по первичке, которая ждёт проверки или не записалась в 1С.',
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

  return (
    <div className="automation-page">
      {selected ? (
        <AutomationSection key={selected.id} kind={selected.id} title={selected.title} onBack={() => setSelected(undefined)} />
      ) : (
        <>
          <header className="automation-header">
            <h1>Автоматизация</h1>
          </header>
          <ul className="automation-catalog" aria-label="Подразделы автоматизации">
            {sections.map((section) => (
              <li key={section.id}>
                <button type="button" className="automation-catalog-card" onClick={() => setSelected(section)}>
                  <span className="automation-catalog-icon"><section.icon size={22} aria-hidden="true" /></span>
                  <span className="automation-catalog-copy">
                    <strong>{section.title}</strong>
                    <span>{section.description}</span>
                  </span>
                  <ChevronRight size={18} aria-hidden="true" />
                </button>
              </li>
            ))}
          </ul>
        </>
      )}
    </div>
  )
}
