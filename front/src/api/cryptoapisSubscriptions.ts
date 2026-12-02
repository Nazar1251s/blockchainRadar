import { createResource, type Entity } from './resource'

/** Події Crypto APIs, на які підписуємось */
const eventTypes: Record<string, string> = {
  ADDRESS_COINS_TRANSACTION_UNCONFIRMED: 'Нова (в mempool)',
  ADDRESS_COINS_TRANSACTION_CONFIRMED: 'Підтверджена',
}

export interface CryptoapisSubscription extends Entity {
  /** IRI адреси; немає — адресу видалили, підписку прибере синхронізація */
  trackedAddress?: string
  address: string
  eventType: string
  referenceId: string
  callbackUrl: string
  active: boolean
  createdAt: string
}

export const cryptoapisSubscriptions = createResource<CryptoapisSubscription, never>(
  '/api/cryptoapis_subscriptions',
)

export function eventTypeTitle(eventType: string) {
  return eventTypes[eventType] ?? eventType
}
