import { createResource, type Entity } from './resource'

/** Значення збігаються з App\Enum\WhiteListType; null — web і api */
export const whiteListTypes = [
  { value: null, title: 'Web і API' },
  { value: 'web', title: 'Web' },
  { value: 'api', title: 'API' },
]

export interface WhiteList extends Entity {
  ip: string
  /** API Platform не віддає null-поля, тому може бути відсутнім */
  type?: string | null
  comment?: string | null
  /** IRI користувачів, наприклад /api/users/1 */
  users: string[]
  createdAt: string
  updatedAt: string
}

export interface WhiteListInput {
  ip: string
  type: string | null
  comment: string | null
  users: string[]
}

export const whiteLists = createResource<WhiteList, WhiteListInput>('/api/white_lists')

export function whiteListTypeTitle(value: string | null | undefined) {
  return whiteListTypes.find((t) => t.value === (value ?? null))?.title ?? String(value)
}
