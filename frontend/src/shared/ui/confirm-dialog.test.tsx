import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { ConfirmDialog } from './confirm-dialog'

function render(props: Partial<Parameters<typeof ConfirmDialog>[0]> = {}) {
  return renderToStaticMarkup(
    <ConfirmDialog
      open
      title="Удалить документ?"
      description="Черновик будет удалён."
      confirmLabel="Удалить"
      onConfirm={() => undefined}
      onCancel={() => undefined}
      {...props}
    />,
  )
}

describe('confirm dialog', () => {
  it('asks the question with a cancel button and a confirm button', () => {
    const html = render()

    expect(html).toContain('Удалить документ?')
    expect(html).toContain('Черновик будет удалён.')
    expect(html).toContain('Отмена')
    expect(html).toContain('cabinet-button-primary')
    expect(html).toContain('role="alertdialog"')
  })

  it('lists what is going to happen', () => {
    const html = render({ details: [{ label: 'Сумма', value: '1 000 ₽' }] })

    expect(html).toContain('ui-confirm-details')
    expect(html).toContain('Сумма')
    expect(html).toContain('1 000 ₽')
  })

  it('marks a destructive confirmation in the danger tone', () => {
    expect(render({ tone: 'danger' })).toContain('ui-confirm-danger')
  })

  it('disables the confirm button while the operation runs', () => {
    expect(render({ busy: true })).toMatch(/<button[^>]*disabled[^>]*>Удалить<\/button>/)
  })

  it('renders nothing when closed', () => {
    expect(render({ open: false })).toBe('')
  })
})
