import { Check, Copy } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { isOneCNavigationLink } from './onec-navigation-url'
import './onec-link.css'

const copyLabel = 'Скопировать ссылку для открытой 1С'
const pasteHint = 'В открытой 1С выберите «Перейти по ссылке» и вставьте её.'

type OneCLinkProps = {
  href: string
  className?: string
  ariaLabel?: string
  children: ReactNode
}

export function OneCLink({ href, className, ariaLabel, children }: OneCLinkProps) {
  const link = (
    <a className={className} href={href} target="_blank" rel="noopener noreferrer" aria-label={ariaLabel}>
      {children}
    </a>
  )

  if (!isOneCNavigationLink(href)) return link

  return <CopyOneCLink key={href} href={href}>{link}</CopyOneCLink>
}

function CopyOneCLink({ href, children }: { href: string; children: ReactNode }) {
  const [status, setStatus] = useState<'idle' | 'copied' | 'manual'>('idle')

  async function copy() {
    try {
      await navigator.clipboard.writeText(href)
      setStatus('copied')
    } catch {
      setStatus('manual')
    }
  }

  return (
    <span
      className="onec-link-group"
      onBlur={(event) => {
        if (!event.currentTarget.contains(event.relatedTarget)) setStatus('idle')
      }}
    >
      {children}
      <button type="button" className="onec-link-copy" aria-label={copyLabel} title={copyLabel} onClick={copy}>
        {status === 'copied' ? <Check size={14} aria-hidden="true" /> : <Copy size={14} aria-hidden="true" />}
      </button>
      <span className="onec-link-feedback">
        <span role="status">
          {status === 'copied' && `Ссылка скопирована. ${pasteHint}`}
          {status === 'manual' && `Скопируйте ссылку из поля. ${pasteHint}`}
        </span>
        {status === 'manual' && (
          <input
            className="onec-link-fallback"
            type="text"
            aria-label="Ссылка на карточку 1С"
            value={href}
            readOnly
            onFocus={(event) => event.currentTarget.select()}
          />
        )}
      </span>
    </span>
  )
}
