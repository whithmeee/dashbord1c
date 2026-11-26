import { ChevronLeft, ChevronRight } from 'lucide-react'
import type { IssuePage } from '../domain/data-quality-pages'
import './data-quality-pager.css'

export function DataQualityPager({ page, onPage }: { page: IssuePage; onPage: (next: number) => void }) {
  if (!page.hasPrevious && !page.hasNext) return null

  return (
    <nav className="data-quality-pager" aria-label="Страницы списка">
      <button type="button" disabled={!page.hasPrevious} onClick={() => onPage(page.page - 1)}>
        <ChevronLeft size={16} />Назад
      </button>
      <span>Страница {page.page}</span>
      <button type="button" disabled={!page.hasNext} onClick={() => onPage(page.page + 1)}>
        Вперёд<ChevronRight size={16} />
      </button>
    </nav>
  )
}
