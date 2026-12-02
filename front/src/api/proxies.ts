import { createResource, type Entity } from './resource'

/** Значення збігаються з App\Enum\ProxyType */
export const proxyTypes = [
  { value: 'http', title: 'HTTP' },
  { value: 'socks5', title: 'SOCKS5' },
]

export interface Proxy extends Entity {
  host: string
  port: number
  type: string
  login?: string
  /** Пароль не віддається, лише чи він заданий */
  passwordSet: boolean
  active: boolean
  lastRequestAt?: string
  lastRequestOk?: boolean
  lastError?: string
}

export interface ProxyInput {
  host: string
  port: number | null
  type: string
  login: string | null
  /** Порожній при зміні — пароль лишається попередній */
  password: string | null
  active: boolean
}

export interface ProxyLog extends Entity {
  /** IRI проксі; немає — запит напряму */
  proxy?: string
  url: string
  ok: boolean
  error?: string
  statusCode?: number
  requestedAt: string
}

export const proxies = createResource<Proxy, ProxyInput>('/api/proxies')
export const proxyLogs = createResource<ProxyLog, never>('/api/proxy_logs')
