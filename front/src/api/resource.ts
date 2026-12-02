import { request } from './client'

export interface Entity {
  '@id': string
  id: number
}

export interface Collection<T> {
  member: T[]
  totalItems: number
}

export type Query = Record<string, string | number>

/** CRUD для ресурсу API Platform. Input — поля, які можна записувати. */
export function createResource<T extends Entity, Input = Omit<T, keyof Entity>>(path: string) {
  return {
    list(query: Query = {}) {
      const params = new URLSearchParams(
        Object.entries(query).map(([key, value]) => [key, String(value)]),
      )
      return request<Collection<T>>('GET', params.size ? `${path}?${params}` : path)
    },
    create: (data: Input) => request<T>('POST', path, data),
    update: (iri: string, data: Partial<Input>) => request<T>('PATCH', iri, data),
    remove: (iri: string) => request<void>('DELETE', iri),
  }
}
