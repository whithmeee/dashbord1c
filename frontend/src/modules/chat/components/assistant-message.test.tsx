import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { mapMessage } from '../domain/chat-mapper'
import { mapChatMessagesToView } from '../model/chat-view-model'
import { AssistantMessage } from './assistant-message'

describe('AssistantMessage', () => {
  it('formats an assistant summary as Markdown and omits raw HTML and remote images', () => {
    const text = '### Итог\n\n- **Продажи выросли**\n- Проверьте остатки\n\n<script>hidden()</script>\n\n![Лого](https://example.com/logo.png)'
    const html = renderToStaticMarkup(<AssistantMessage message={{ id: '7', author: 'assistant', text }} />)

    expect(html).toContain('<h3>Итог</h3>')
    expect(html).toContain('<li><strong>Продажи выросли</strong></li>')
    expect(html).toContain('<li>Проверьте остатки</li>')
    expect(html).not.toContain('hidden()')
    expect(html).not.toContain('https://example.com/logo.png')
  })

  it('renders a Markdown financial summary as a table and preserves the written figures', () => {
    const text = [
      '### Продажи по месяцам',
      '',
      '| Месяц | Выручка |',
      '| --- | --- |',
      '| Январь | 6 666 110,16 |',
      '| Февраль | −17,00 |',
      '| Итого | **6 666 093,16** |',
    ].join('\n')
    const html = renderToStaticMarkup(<AssistantMessage message={{ id: '7', author: 'assistant', text }} />)

    expect(html).toContain('<table>')
    expect(html).toContain('<th scope="col">Месяц</th>')
    expect(html).toContain('<td>Январь</td>')
    expect(html).toContain('<td class="chat-widget-number">6 666 110,16</td>')
    expect(html).toContain('<td class="chat-widget-number">−17,00</td>')
    expect(html).toContain('<tr class="chat-widget-total">')
    expect(html).toContain('<strong>6 666 093,16</strong>')
    expect(html).not.toContain('| --- |')
  })

  it('shows readable dates and labels while hiding unresolved 1C identifiers', () => {
    const html = renderToStaticMarkup(<AssistantMessage message={{
      id: '7',
      author: 'assistant',
      text: 'Результаты за июль.',
      widget: {
        title: 'AccumulationRegister_Продажи_RecordType, 01.07.2026 – 31.07.2026',
        columns: [
          { key: 'name', label: 'Контрагент', type: 'string' },
          { key: 'Recorder', label: 'Recorder', type: 'string' },
          { key: 'Period', label: 'Period', type: 'string' },
          { key: 'amount', label: 'Сумма: Сумма', type: 'number' },
        ],
        rows: [{ name: 'a1000000-0000-4000-8000-000000000001', Recorder: 'b1000000-0000-4000-8000-000000000001', Period: '2026-07-14T13:41:52', amount: '1500.50' }],
        totals: {},
      },
    }} />)

    expect(html).toContain('>Продажи</strong>')
    expect(html).toContain('>01.07.2026 – 31.07.2026</span>')
    expect(html).toContain('>Сумма</th>')
    expect(html).toContain('Дата движения')
    expect(html).toContain('14.07.2026 13:41')
    expect(html).toContain('Название в 1С недоступно')
    expect(html).not.toContain('Recorder')
    expect(html).not.toContain('a1000000-0000-4000-8000-000000000001')
    expect(html).not.toContain('b1000000-0000-4000-8000-000000000001')
  })

  it('renders stored query results with exact decimal text, totals, and the 1C note', () => {
    const message = mapMessage({
      id: 7,
      chat_id: 4,
      integration_id: 9,
      role: 'assistant',
      content: '**Результаты за месяц**',
      created_at: '2026-11-05T12:01:00Z',
      widget: {
        title: 'Реализации',
        columns: [
          { key: 'code', label: 'Номер документа', type: 'string' },
          { key: 'amount', label: 'Сумма документа', type: 'number' },
        ],
        rows: [{ code: '001234', amount: '9007199254740993.1200' }],
        totals: { code: 'Итого', amount: 125000.5 },
        rows_total: 4,
        note: 'Валюта неизвестна.',
      },
    })
    const [view] = mapChatMessagesToView([message])
    const html = renderToStaticMarkup(<AssistantMessage message={view} />)

    expect(html).toContain('<strong>Результаты за месяц</strong>')
    expect(html).toContain('<td>001234</td>')
    expect(html).toContain('<td class="chat-widget-number">9\u00a0007\u00a0199\u00a0254\u00a0740\u00a0993,1200</td>')
    expect(html).toContain('<td class="chat-widget-number">125\u00a0000,5</td>')
    expect(html).toContain('<tfoot')
    expect(html).toContain('Показано строк: 1 из 4')
    expect(html).toContain('Валюта неизвестна.')
  })

  it('opens validated 1C links and hides unsafe link values', () => {
    const html = renderToStaticMarkup(<AssistantMessage message={{ id: '7', author: 'assistant', text: 'Источники', widget: {
      title: 'Документы', columns: [{ key: 'url', label: 'Источник', type: 'link' }],
      rows: [{ url: 'https://1c.example/#e1cib/data' }, { url: 'javascript:alert(1)' }], totals: {},
    } }} />)

    expect(html).toContain('href="https://1c.example/#e1cib/data"')
    expect(html).toContain('Открыть в 1С')
    expect(html).not.toContain('javascript:')
  })

  it('shows the invoice choices from the stored assistant message', () => {
    const message = mapMessage({ id: 8, chat_id: 4, integration_id: 9, role: 'assistant', content: 'Какой счёт нужен?',
      created_at: '2026-11-05T12:01:00Z', widget: null, choices: ['Выставить счёт покупателю', 'Внести счёт от поставщика'] })
    const [view] = mapChatMessagesToView([message])
    const html = renderToStaticMarkup(<AssistantMessage message={view} onChoose={() => undefined} />)

    expect(html).toContain('>Выставить счёт покупателю</button>')
    expect(html).toContain('>Внести счёт от поставщика</button>')
    expect(renderToStaticMarkup(<AssistantMessage message={view} />)).not.toContain('Варианты ответа')
  })

  it('shows the complete row count without an empty totals row', () => {
    const html = renderToStaticMarkup(<AssistantMessage message={{
      id: '7',
      author: 'assistant',
      text: 'Найдена одна организация.',
      widget: {
        title: 'Организации',
        columns: [{ key: 'name', label: 'Название', type: 'string' }],
        rows: [{ name: 'ООО Ромашка' }],
        totals: {},
        rowsTotal: 1,
      },
    }} />)

    expect(html).toContain('Показано строк: 1</span>')
    expect(html).not.toContain('<tfoot')
  })

  it('keeps the summary and shows an empty state for a widget without columns or rows', () => {
    const html = renderToStaticMarkup(<AssistantMessage message={{
      id: '7',
      author: 'assistant',
      text: 'За этот период результатов нет.',
      widget: { title: 'Реализации', columns: [], rows: [], totals: {} },
    }} />)

    expect(html).toContain('<p>За этот период результатов нет.</p>')
    expect(html).toContain('Нет строк для отображения.')
    expect(html).not.toContain('<table')
  })
})
