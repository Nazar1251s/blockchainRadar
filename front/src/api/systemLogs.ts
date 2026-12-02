import { createResource, type Entity } from './resource'

/** Значення збігаються з App\Enum\LogLevel */
export const logLevels = [
  { value: 'success', title: 'Успіх', color: 'success', icon: 'mdi-check-circle-outline' },
  { value: 'info', title: 'Інфо', color: 'info', icon: 'mdi-information-outline' },
  { value: 'warning', title: 'Попередження', color: 'warning', icon: 'mdi-alert-outline' },
  { value: 'error', title: 'Помилка', color: 'error', icon: 'mdi-alert-octagon-outline' },
]

/** Значення збігаються з App\Enum\LogChannel */
export const logChannels = [
  { value: 'auth', title: 'Вхід' },
  { value: 'admin', title: 'Адмінка' },
  { value: 'transactions', title: 'Транзакції' },
  { value: 'providers', title: 'Провайдери' },
  { value: 'system', title: 'Система' },
]

export interface SystemLog extends Entity {
  level: string
  channel: string
  message: string
  context?: Record<string, unknown>
  /** Хто виконав дію; немає — система (розклад, вебхук) */
  userEmail?: string
  ip?: string
  createdAt: string
}

export const systemLogs = createResource<SystemLog, never>('/api/system_logs')

export function levelInfo(value: string) {
  return logLevels.find((level) => level.value === value) ?? { value, title: value, color: undefined, icon: undefined }
}

export function channelTitle(value: string) {
  return logChannels.find((channel) => channel.value === value)?.title ?? value
}
