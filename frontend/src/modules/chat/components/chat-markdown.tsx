import { OneCLink } from '../../../shared/ui/onec-link'
import Markdown, { type Components, type ExtraProps, type Options } from 'react-markdown'
import remarkGfm from 'remark-gfm'
import { isOneCNavigationLink } from '../../../shared/ui/onec-navigation-url'

type MarkdownChild = NonNullable<ExtraProps['node']>['children'][number]

const plugins: Options['remarkPlugins'] = [[remarkGfm, { singleTilde: false }]]
const numericText = /^[+−-]?(?:\d+|\d{1,3}(?:[ \u00a0\u202f]\d{3})+)(?:[,.]\d+)?(?:\s*[%₽$€])?$/u
const totalLabel = /^(?:итого|всего|total):?$/iu

const components: Components = {
  a: ({ children, href, title }) => href && isOneCNavigationLink(href)
    ? <OneCLink href={href}>{children}</OneCLink>
    : <a href={href} title={title}>{children}</a>,
  table: ({ children }) => (
    <div className="chat-widget chat-widget-markdown">
      <div className="chat-widget-scroll" role="region" aria-label="Таблица из ответа" tabIndex={0}>
        <table>{children}</table>
      </div>
    </div>
  ),
  th: ({ children, style }) => <th scope="col" style={style}>{children}</th>,
  tr: ({ children, node }) => {
    const firstCell = node?.children.find((child) => child.type === 'element' && child.tagName === 'td')
    const isTotal = firstCell && totalLabel.test(plainText(firstCell).trim())

    return <tr className={isTotal ? 'chat-widget-total' : undefined}>{children}</tr>
  },
  td: ({ children, node, style }) => {
    const text = node?.children.map(plainText).join('').trim() ?? ''
    const alignNumber = !style?.textAlign && numericText.test(text)

    return <td className={alignNumber ? 'chat-widget-number' : undefined} style={style}>{children}</td>
  },
}

export function ChatMarkdown({ text }: { text: string }) {
  return (
    <div className="chat-markdown">
      <Markdown skipHtml disallowedElements={['img']} remarkPlugins={plugins} components={components}>
        {text}
      </Markdown>
    </div>
  )
}

function plainText(node: MarkdownChild): string {
  switch (node.type) {
    case 'text':
      return node.value
    case 'element':
      return node.children.map(plainText).join('')
    default:
      return ''
  }
}
