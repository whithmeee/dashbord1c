import { buildApiUrl, resolveApiBaseUrl } from './api-config'
import { ApiError, createHttpError } from './api-error'
import { CsrfManager, readBrowserCookie, type CookieReader } from './csrf'
import { readServerEvents, type ServerEvent } from './server-events'

export type RequestOptions = {
  signal?: AbortSignal
  headers?: Record<string, string>
}

export type ApiClient = {
  get<Response>(path: string, options?: RequestOptions): Promise<Response>
  post<Response>(path: string, body?: unknown, options?: RequestOptions): Promise<Response>
  postForm<Response>(path: string, body: FormData, options?: RequestOptions): Promise<Response>
  postStream(path: string, body: unknown, onEvent: (event: ServerEvent) => void, options?: RequestOptions): Promise<void>
  patch<Response>(path: string, body?: unknown, options?: RequestOptions): Promise<Response>
  delete<Response = undefined>(path: string, options?: RequestOptions): Promise<Response>
}

export type ApiClientOptions = {
  baseUrl?: string
  fetcher?: typeof fetch
  readCookie?: CookieReader
}

type HttpMethod = 'GET' | 'POST' | 'PATCH' | 'DELETE'

export function createApiClient(options: ApiClientOptions = {}): ApiClient {
  const baseUrl = resolveApiBaseUrl(
    options.baseUrl ?? import.meta.env.VITE_API_BASE_URL,
  )
  const fetcher = (options.fetcher ?? globalThis.fetch).bind(globalThis)
  const csrf = new CsrfManager({
    baseUrl,
    fetcher,
    readCookie: options.readCookie ?? readBrowserCookie,
  })

  async function withCsrf<Result>(
    requestOptions: RequestOptions,
    run: (csrfToken: string) => Promise<Result>,
  ): Promise<Result> {
    try {
      return await run(await csrf.token(requestOptions.signal))
    } catch (error) {
      if (!(error instanceof ApiError) || error.status !== 419) {
        throw error
      }

      return run(await csrf.refresh(requestOptions.signal))
    }
  }

  async function request<Response>(
    method: HttpMethod,
    path: string,
    body: unknown,
    requestOptions: RequestOptions,
  ): Promise<Response> {
    if (method === 'GET') {
      return execute(method, path, body, requestOptions)
    }

    return withCsrf(requestOptions, (csrfToken) => execute(method, path, body, requestOptions, csrfToken))
  }

  async function stream(
    path: string,
    body: unknown,
    onEvent: (event: ServerEvent) => void,
    requestOptions: RequestOptions,
  ): Promise<void> {
    const headers = { ...requestOptions.headers, Accept: 'application/json, text/event-stream' }

    await withCsrf(requestOptions, async (csrfToken) => {
      const response = await send('POST', path, body, { ...requestOptions, headers }, csrfToken)
      const contentType = response.headers.get('content-type') ?? ''

      if (!contentType.includes('text/event-stream')) {
        onEvent({ event: 'message', data: await response.json() })

        return
      }

      try {
        await readServerEvents(response.body ?? new ReadableStream({ start: (controller) => controller.close() }), onEvent)
      } catch (error) {
        if (requestOptions.signal?.aborted || error instanceof ApiError) {
          throw error
        }

        throw ApiError.network(error)
      }
    })
  }

  async function execute<Response>(
    method: HttpMethod,
    path: string,
    body: unknown,
    requestOptions: RequestOptions,
    csrfToken?: string,
  ): Promise<Response> {
    return readResponse<Response>(await send(method, path, body, requestOptions, csrfToken))
  }

  async function send(
    method: HttpMethod,
    path: string,
    body: unknown,
    requestOptions: RequestOptions,
    csrfToken?: string,
  ): Promise<globalThis.Response> {
    const headers: Record<string, string> = { Accept: 'application/json', ...requestOptions.headers }
    const init: RequestInit = {
      credentials: 'include',
      headers,
      method,
      signal: requestOptions.signal,
    }

    if (body instanceof FormData) {
      init.body = body
    } else if (body !== undefined) {
      headers['Content-Type'] = 'application/json'
      init.body = JSON.stringify(body)
    }

    if (csrfToken) {
      headers['X-XSRF-TOKEN'] = csrfToken
    }

    let response: globalThis.Response

    try {
      response = await fetcher(buildApiUrl(baseUrl, path), init)
    } catch (error) {
      if (requestOptions.signal?.aborted) {
        throw error
      }

      throw ApiError.network(error)
    }

    if (!response.ok) {
      throw await createHttpError(response, path)
    }

    return response
  }

  return {
    get: (path, requestOptions = {}) =>
      request('GET', path, undefined, requestOptions),
    post: (path, body, requestOptions = {}) =>
      request('POST', path, body, requestOptions),
    postForm: (path, body, requestOptions = {}) =>
      request('POST', path, body, requestOptions),
    postStream: (path, body, onEvent, requestOptions = {}) =>
      stream(path, body, onEvent, requestOptions),
    patch: (path, body, requestOptions = {}) =>
      request('PATCH', path, body, requestOptions),
    delete: (path, requestOptions = {}) =>
      request('DELETE', path, undefined, requestOptions),
  }
}

async function readResponse<Response>(response: globalThis.Response): Promise<Response> {
  if (response.status === 204) {
    return undefined as Response
  }

  const contentType = response.headers.get('content-type') ?? ''

  if (contentType.includes('application/json')) {
    return (await response.json()) as Response
  }

  return (await response.text()) as Response
}
