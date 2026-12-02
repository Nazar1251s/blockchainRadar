import { ApiError, request } from './client'

export interface User {
  email: string
  roles: string[]
  /** IP, з яким бекенд бачить поточний запит */
  ip: string | null
  /** IP_WHITELIST_ENABLED на бекенді */
  ipWhiteListEnabled: boolean
  /** Задано OLLAMA_URL: доступне AI-пояснення транзакцій */
  aiEnabled: boolean
}

export const authApi = {
  /** null — користувач не увійшов */
  async me() {
    try {
      return await request<User>('GET', '/api/me', undefined, { handleUnauthorized: false })
    } catch (e) {
      if (e instanceof ApiError) return null
      throw e
    }
  },

  async login(email: string, password: string) {
    try {
      await request<void>(
        'POST',
        '/api/login',
        { email, password },
        { contentType: 'application/json', handleUnauthorized: false },
      )
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) {
        throw new ApiError(401, 'Невірний email або пароль')
      }
      throw e
    }
  },

  logout: () => request<void>('POST', '/api/logout'),
}
