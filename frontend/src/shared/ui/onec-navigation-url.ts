export function isOneCNavigationLink(href: string): boolean {
  const url = URL.canParse(href) ? new URL(href) : null

  return url !== null
    && (url.protocol === 'https:' || url.protocol === 'http:')
    && !url.username
    && !url.password
    && url.hash.startsWith('#e1cib/')
}
