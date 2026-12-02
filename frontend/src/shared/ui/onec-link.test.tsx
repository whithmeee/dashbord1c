import { act, create } from 'react-test-renderer'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { OneCLink } from './onec-link'

const href = 'http://base.test/OdataTestAI/#e1cib/data/Catalog.Контрагенты?ref=example'

afterEach(() => vi.unstubAllGlobals())

describe('OneCLink', () => {
  it('copies the full link and explains how to open it in a running session', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined)
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    const view = create(<OneCLink href={href}>Открыть в 1С</OneCLink>)

    await act(async () => view.root.findByType('button').props.onClick())

    expect(writeText).toHaveBeenCalledWith(href)
    expect(view.root.findByProps({ role: 'status' }).children.join('')).toContain('Перейти по ссылке')
    expect(view.root.findByType('a').props.target).toBe('_blank')
  })

  it('offers text for manual copying when clipboard access fails', async () => {
    vi.stubGlobal('navigator', { clipboard: { writeText: vi.fn().mockRejectedValue(new Error('blocked')) } })
    const view = create(<OneCLink href={href}>Открыть в 1С</OneCLink>)

    await act(async () => view.root.findByType('button').props.onClick())

    expect(view.root.findByType('input').props.value).toBe(href)
    expect(view.root.findByType('input').props.readOnly).toBe(true)
  })

  it('leaves ordinary web links without a copy action', () => {
    const view = create(<OneCLink href="https://base.test/">Открыть в 1С</OneCLink>)

    expect(view.root.findAllByType('button')).toHaveLength(0)
  })
})
