import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

function zIndexOf(url: URL, selector: string): number {
  const css = readFileSync(url, 'utf8')
  const rule = css.match(new RegExp(`${selector.replace('.', '\\.')}\\s*{[^}]*}`))?.[0] ?? ''
  return Number(rule.match(/z-index:\s*(\d+)/)?.[1])
}

const adminDialog = zIndexOf(new URL('../../modules/admin/admin.css', import.meta.url), '.admin-dialog')

describe('popup layers', () => {
  it('opens select lists above the admin dialog they belong to', () => {
    expect(zIndexOf(new URL('./select.css', import.meta.url), '.ui-select-content')).toBeGreaterThan(adminDialog)
  })

  it('opens the calendar above the admin dialog', () => {
    expect(zIndexOf(new URL('./calendar.css', import.meta.url), '.ui-calendar-popover')).toBeGreaterThan(adminDialog)
  })
})
