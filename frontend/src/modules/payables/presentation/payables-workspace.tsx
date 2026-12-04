import { RefreshCw } from 'lucide-react'
import { useState } from 'react'
import { DatePicker } from '../../../shared/ui/calendar-field'
import { Select } from '../../../shared/ui/select'
import type { PayablesQuery, PayablesReport, PayablesSupplier } from '../domain/payables'
import { today } from './payables-format'
import { PayablesNotices, PayablesOverview, PayablesTerms } from './payables-overview'
import { PayablesSupplierDialog } from './payables-supplier-dialog'
import { PayablesTable } from './payables-table'

type IntegrationOption = { readonly id: number; readonly name: string }

export function PayablesWorkspace({ report, query, integrations, scanning, progress, onQueryChange, onRefresh }: {
  report: PayablesReport
  query: PayablesQuery
  integrations: readonly IntegrationOption[]
  scanning: boolean
  progress: number
  onQueryChange: (changes: Partial<PayablesQuery>) => void
  onRefresh: () => void
}) {
  const [opened, setOpened] = useState<PayablesSupplier>()
  const organizations = [{ value: '', label: 'Все организации' }, ...report.organizations.map((item) => ({ value: item.id, label: item.name }))]

  return (
    <section className="month-close-page" data-testid="payables-page">
      <header className="month-close-heading">
        <div>
          <span>1С · РАСЧЁТЫ С ПОСТАВЩИКАМИ</span>
          <h1>Контроль кредиторки</h1>
          <p>Кому и сколько мы должны, когда наступает срок оплаты и из каких документов сложился остаток.</p>
        </div>
        <div className="month-close-filters payables-filters">
          <label>База 1С<Select ariaLabel="База 1С" value={String(query.integrationId)} options={integrations.map((item) => ({ value: String(item.id), label: item.name }))} onValueChange={(value) => onQueryChange({ integrationId: Number(value), organization: undefined, page: 1 })} /></label>
          {report.organizations.length > 1 && (
            <label>Организация<Select ariaLabel="Организация" value={query.organization ?? ''} options={organizations} onValueChange={(value) => onQueryChange({ organization: value === '' ? undefined : value, page: 1 })} /></label>
          )}
          <label>Дата отчёта<DatePicker ariaLabel="Дата отчёта по кредиторке" value={query.date} onValueChange={(value) => onQueryChange({ date: value > today() ? today() : value, organization: undefined, page: 1 })} /></label>
          <button className="cabinet-button cabinet-button-primary" type="button" disabled={scanning} onClick={onRefresh}><RefreshCw className={scanning ? 'month-close-spinner' : ''} size={17} />{scanning ? `Обновляем ${progress}%` : 'Обновить'}</button>
        </div>
      </header>
      {scanning && <div className="month-close-progress" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={progress}><span style={{ width: `${progress}%` }} /></div>}
      <PayablesNotices notices={report.notices} />
      <PayablesOverview summary={report.summary} asOf={report.asOf} />
      <PayablesTerms summary={report.summary} available={report.termsAvailable} />
      <PayablesTable report={report} query={query} onQueryChange={onQueryChange} onOpen={setOpened} />
      {opened && <PayablesSupplierDialog key={opened.key} query={query} supplier={opened} onClose={() => setOpened(undefined)} />}
    </section>
  )
}
