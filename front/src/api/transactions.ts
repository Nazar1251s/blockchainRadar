import { request } from './client'
import { createResource, type Entity } from './resource'

/** Значення збігаються з App\Enum\TransactionStatus */
export const transactionStatuses = [
  { value: 'pending', title: 'Очікує', color: 'warning' },
  { value: 'confirmed', title: 'Підтверджена', color: 'success' },
  { value: 'invalid', title: 'Невалідна', color: 'error' },
]

/** Значення збігаються з App\Enum\TransactionSource */
export const transactionSources = [
  { value: 'blockchain_poll', title: 'Опитування blockchain.info' },
  { value: 'blockchain_socket', title: 'Websocket blockchain.info' },
  { value: 'blockchain_hash', title: 'Перевірка за хешем' },
  { value: 'cryptoapis_webhook', title: 'Вебхук Crypto APIs' },
  { value: 'manual', title: 'Вручну' },
]

/** Значення збігаються з App\Enum\Provider */
const providers: Record<string, string> = {
  cryptoapis: 'Crypto APIs',
  blockchain: 'Blockchain.com',
  blockchair: 'Blockchair',
}

/** Поля, які API Platform не віддає, коли вони null, позначені як необов'язкові */
export interface Transaction extends Entity {
  /** IRI мережі */
  chain: string
  hash: string
  address: string
  fromAddress?: string
  /** IRI відстежуваної адреси */
  trackedAddress: string
  /** Яким каналом виявлено */
  source: string
  /** Тікер з мережі, наприклад BTC */
  symbol?: string
  status: string
  /** Немає — ще не перевірено */
  valid?: boolean
  validMessage?: string
  occurredAt?: string
  amount?: string
  manuallyConfirmed: boolean
  createdAt: string
}

export interface TransactionRate {
  provider: string
  stage: string
  rateUsd?: string
  rateAt?: string
  amountUsd?: string
  feeUsd?: string
}

export interface TransactionDetails extends Transaction {
  provider?: string
  providerPayload?: unknown
  statusUpdatedAt?: string
  nextStatusCheckAt?: string
  statusCheckCount: number
  messageHistory: unknown[]
  fee?: string
  confirmedAt?: string
  confirmedAmount?: string
  confirmedFee?: string
  rates: TransactionRate[]
  updatedAt: string
}

export interface TransactionExplanation {
  text: string
  generatedAt: string
}

const resource = createResource<Transaction, never>('/api/transactions')

export const transactions = {
  list: resource.list,
  get: (iri: string) => request<TransactionDetails>('GET', iri),
  confirm: (iri: string) => request<TransactionDetails>('POST', `${iri}/confirm`),
  /** Пояснення від мовної моделі (Ollama); бекенд кешує його, поки дані транзакції не зміняться */
  explain: (iri: string) => request<TransactionExplanation>('POST', `${iri}/explain`),
}

export function statusInfo(status: string) {
  return transactionStatuses.find((s) => s.value === status) ?? { title: status, color: undefined }
}

export function sourceTitle(source: string) {
  return transactionSources.find((s) => s.value === source)?.title ?? source
}

/** Повідомлення в історії: { at, text, source } (старі записи — просто рядки) */
export function messageText(message: unknown) {
  if (typeof message === 'string') return { at: undefined, text: message }
  const m = message as { at?: string; text?: string }
  return { at: m.at, text: m.text ?? JSON.stringify(message) }
}

export function providerTitle(provider: string | undefined) {
  return provider ? (providers[provider] ?? provider) : '—'
}

/** 0.369000000000000000 → 0.369 */
export function formatAmount(value: string | undefined) {
  if (value === undefined) return '—'
  return value.includes('.') ? value.replace(/\.?0+$/, '') : value
}

export function formatUsd(value: string | undefined) {
  if (value === undefined) return '—'
  return Number(value).toLocaleString('uk-UA', { style: 'currency', currency: 'USD' })
}

export function formatDate(value: string | undefined) {
  return value ? new Date(value).toLocaleString('uk-UA') : '—'
}

/** Різниця між двома датами: «1 год 5 хв», «40 с» */
export function formatDiff(from: string | undefined, to: string | undefined) {
  if (!from || !to) return '—'
  let seconds = Math.round(Math.abs(new Date(to).getTime() - new Date(from).getTime()) / 1000)
  const parts: string[] = []
  for (const [size, unit] of [
    [86400, 'д'],
    [3600, 'год'],
    [60, 'хв'],
  ] as const) {
    if (seconds >= size) {
      parts.push(`${Math.floor(seconds / size)} ${unit}`)
      seconds %= size
    }
  }
  if (seconds || !parts.length) parts.push(`${seconds} с`)
  return parts.join(' ')
}
