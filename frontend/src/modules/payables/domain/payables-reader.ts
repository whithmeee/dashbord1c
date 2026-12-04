export function record(value: unknown, path: string): Record<string, unknown> {
  if (!value || typeof value !== 'object' || Array.isArray(value)) throw invalid(`${path} must be an object`)
  return value as Record<string, unknown>
}

export function list(value: unknown, path: string): readonly unknown[] {
  if (!Array.isArray(value)) throw invalid(`${path} must be an array`)
  return value
}

export function text(value: unknown, path: string): string {
  if (typeof value !== 'string') throw invalid(`${path} must be a string`)
  return value
}

export function optionalText(value: unknown, path: string): string | null {
  return value === null || value === undefined ? null : text(value, path)
}

export function integer(value: unknown, path: string): number {
  if (!Number.isInteger(value)) throw invalid(`${path} must be an integer`)
  return value as number
}

export function money(value: unknown, path: string): number {
  const amount = typeof value === 'string' && value.trim() !== '' ? Number(value) : Number.NaN
  if (!Number.isFinite(amount)) throw invalid(`${path} must be a decimal string`)
  return amount
}

export function optionalMoney(value: unknown, path: string): number | null {
  return value === null || value === undefined ? null : money(value, path)
}

function invalid(message: string): Error {
  return new Error(`Invalid payables response: ${message}`)
}
