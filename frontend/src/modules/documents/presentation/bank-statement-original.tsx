import { useEffect, useRef } from 'react'
import { ExternalLink } from 'lucide-react'

export function BankStatementOriginal({ file }: { file: File }) {
  const links = useRef<string[]>([])

  useEffect(() => {
    const current = links.current
    return () => {
      for (const link of current) URL.revokeObjectURL(link)
      current.length = 0
    }
  }, [])

  function show() {
    const name = file.name.toLowerCase()
    const type = name.endsWith('.pdf') ? 'application/pdf' : name.endsWith('.png') ? 'image/png' : 'image/jpeg'
    const link = URL.createObjectURL(new Blob([file], { type }))
    links.current.push(link)
    window.open(link, '_blank', 'noopener,noreferrer')
  }

  return <button type="button" className="cabinet-button bank-statement-original" onClick={show}>
    <ExternalLink size={16} aria-hidden="true" /> Открыть исходную выписку
  </button>
}
