export class ApiError extends Error {
  constructor(
    readonly status: number,
    message: string,
    /** Помилки валідації: поле → тексти */
    readonly violations: Record<string, string[]> = {},
  ) {
    super(message)
  }
}

export function errorMessage(e: unknown) {
  return e instanceof Error ? e.message : 'Невідома помилка'
}

interface Violation {
  propertyPath: string
  message: string
}

const messages: Record<number, string> = {
  401: 'Сесія завершилася, увійди знову',
  403: 'Немає доступу',
  404: 'Запис не знайдено',
  409: 'Запис використовується в інших даних',
  422: 'Перевір правильність полів',
}

interface RequestOptions {
  contentType?: string
  /** false — 401 тут очікуваний, обробник завершеної сесії не потрібен */
  handleUnauthorized?: boolean
}

let onUnauthorized: () => unknown = () => {}

/** Що робити, коли сесія завершилася. Клієнт не знає про роутер і стор. */
export function setUnauthorizedHandler(handler: () => unknown) {
  onUnauthorized = handler
}

function defaultContentType(method: string) {
  return method === 'PATCH' ? 'application/merge-patch+json' : 'application/ld+json'
}

export async function request<T>(
  method: string,
  url: string,
  body?: unknown,
  { contentType = defaultContentType(method), handleUnauthorized = true }: RequestOptions = {},
): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/ld+json' }
  if (body !== undefined) headers['Content-Type'] = contentType

  let res: Response
  try {
    res = await fetch(url, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    })
  } catch {
    throw new ApiError(0, 'Немає зв’язку з сервером')
  }

  if (res.status === 401 && handleUnauthorized) await onUnauthorized()

  if (!res.ok) {
    const data: { violations?: Violation[]; message?: string } | null = await res
      .json()
      .catch(() => null)
    const violations: Record<string, string[]> = {}
    for (const { propertyPath, message } of data?.violations ?? []) {
      ;(violations[propertyPath] ??= []).push(message)
    }
    // 403 від перевірки білого списку IP приходить з поясненням від бекенду
    const serverMessage = res.status === 403 && data?.message
    throw new ApiError(
      res.status,
      serverMessage || messages[res.status] || 'Помилка сервера, спробуй пізніше',
      violations,
    )
  }

  return res.status === 204 ? (undefined as T) : res.json()
}
