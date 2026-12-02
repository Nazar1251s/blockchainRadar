import { createResource, type Entity } from './resource'

/** Тільки читання: id та email для вибору користувачів */
export interface User extends Entity {
  email: string
}

export const users = createResource<User, never>('/api/users')
