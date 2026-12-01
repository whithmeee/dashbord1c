import type { ContractMatch, DocumentData, DocumentParty } from '../domain/document-draft'
import { kindOf } from '../domain/document-kinds'
import { STOCK_TRANSFER } from '../domain/document-transfer'
import { formatDocumentAmount, formatDocumentDate } from './document-status'
import { ReconciliationPreview } from './reconciliation-fields'
import './document-preview.css'

const stockQuantity = new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 4 })

const matchLabels: Record<ContractMatch, string> = {
  found: 'Найден в 1С',
  matched: 'Подобран, проверьте',
  missing: 'Нет в 1С',
  ambiguous: 'Требуется выбор',
  mismatch: 'Реквизиты не совпали',
  unavailable: 'Проверка недоступна',
}

export function DocumentPreview({ data }: { data: DocumentData }) {
  const kind = kindOf(data)
  const transfer = data.type === STOCK_TRANSFER
  const rowClass = transfer ? 'document-preview-row document-preview-transfer-row' : data.warehouseMode === 'none'
    ? 'document-preview-row'
    : 'document-preview-row document-preview-row-with-warehouse'

  return (
    <article className="document-preview" data-testid="document-preview">
      <header>
        <span>{kind.label}</span>
        <h3>№ {data.number || '—'} от {formatDocumentDate(data.date)}</h3>
      </header>
      <div className="document-preview-parties">
        {!transfer && <Party title={kind.counterpartyLabel} party={data.counterparty} />}
        <Party title={kind.organizationLabel} party={data.buyer} />
      </div>
      {transfer && (
        <div className="document-preview-parties">
          <section><span>Склад-отправитель</span><strong>{data.transfer?.sourceName || '—'}</strong></section>
          <section><span>Склад-получатель</span><strong>{data.transfer?.destinationName || '—'}</strong></section>
        </div>
      )}
      {!transfer && !data.reconciliation && <p className="document-preview-contract">
        Договор контрагента: {data.contract.number && `№ ${data.contract.number} `}
        {data.contract.date && `от ${formatDocumentDate(data.contract.date)} `}
        {data.contract.catalogName && `· В 1С: «${data.contract.catalogName}» `}<MatchBadge match={data.contract.match} />
      </p>}
      {data.cash && (
        <div className="document-preview-contract">
          {data.cash.cashName && <p>Касса {data.cash.cashName}</p>}
          {data.cash.base && <p>Основание — {data.cash.base}</p>}
          {data.cash.purpose && <p>Назначение — {data.cash.purpose}</p>}
          {data.cash.application && <p>Приложение — {data.cash.application}</p>}
        </div>
      )}
      {kind.requiresBasis && (
        <p className="document-preview-contract">
          Исходный документ: № {data.baseDocument.number || '—'} от {formatDocumentDate(data.baseDocument.date)} <MatchBadge match={data.baseDocument.match} />
        </p>
      )}
      {kind.hasItems && (
        <div className="document-preview-table" role="table" aria-label="Позиции документа">
          <div className={`${rowClass} document-preview-head`} role="row">
            <span>№</span><span>Наименование</span><span>Кол-во</span>{transfer ? <span>Ед.</span> : <><span>Цена</span><span>Сумма</span><span>НДС</span></>}<span>В 1С</span>
            {!transfer && data.warehouseMode !== 'none' && <span>Склад</span>}
          </div>
          {data.items.map((item, index) => (
            <div className={rowClass} role="row" key={`${index}-${item.name}`}>
              <span>{index + 1}</span>
              <strong>
                {item.name || '—'}
                {kind.mixedItems && <small> · {item.lineType === 'goods' ? 'Товар' : item.lineType === 'services' ? 'Услуга' : 'Тип не указан'}</small>}
              </strong>
              <span>{transfer ? stockQuantity.format(item.quantity) : formatDocumentAmount(item.quantity)}</span>
              {transfer ? <span>{item.unitName || item.unit || '—'}</span> : <>
                <span>{formatDocumentAmount(item.price)}</span>
                <span>{formatDocumentAmount(item.amount)}</span>
                <span>{item.vatRate || '—'}</span>
              </>}
              <MatchBadge match={item.match} />
              {!transfer && data.warehouseMode !== 'none' && <span>{kind.mixedItems && item.lineType !== 'goods' ? '—' : (data.warehouseMode === 'header' ? data.warehouseName : item.warehouseName) ?? '—'}</span>}
            </div>
          ))}
        </div>
      )}
      {data.reconciliation ? <ReconciliationPreview act={data.reconciliation} /> : !transfer && <footer>
        <span>Итого с НДС</span>
        <strong>{formatDocumentAmount(data.total)} ₽</strong>
      </footer>}
      {kind.vatTotal && <p className="document-preview-contract">В том числе НДС: {formatDocumentAmount(data.vatTotal)} ₽</p>}
      <p className="document-preview-note">
        {data.reconciliation
          ? 'Акт будет записан в 1С непроведённым. Строки и остатки в предпросмотре взяты из XML.'
          : 'В 1С документ попадёт непроведённым, провести его нужно будет вручную. Показаны сохранённые данные: после правок нажмите «Сохранить и проверить».'}
      </p>
    </article>
  )
}

function Party({ title, party }: { title: string; party: DocumentParty }) {
  const details = [party.inn && `ИНН ${party.inn}`, party.kpp && `КПП ${party.kpp}`].filter(Boolean).join(', ')

  return (
    <section>
      <span>{title}</span>
      <strong>{party.name || 'Не распознан'}</strong>
      {details && <small>{details}</small>}
      <small>
        В 1С: {party.catalogName ? `«${party.catalogName}» ` : ''}<MatchBadge match={party.match} />
      </small>
    </section>
  )
}

function MatchBadge({ match }: { match: ContractMatch }) {
  return <em className={`document-preview-match document-preview-match-${match}`}>{matchLabels[match]}</em>
}
