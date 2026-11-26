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
