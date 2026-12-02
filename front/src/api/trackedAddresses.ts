import { createResource, type Entity } from './resource'

export interface TrackedAddress extends Entity {
  address: string
  /** Результат перевірки на бекенді */
  valid: boolean
  /** IRI мережі, наприклад /api/chains/1 */
  chain: string
  createdAt: string
  /** Коли востаннє опитано blockchain.info */
  transactionsCheckedAt?: string
  /** Остання помилка підписки Crypto APIs */
  cryptoapisError?: string
}

export interface TrackedAddressInput {
  address: string
  chain: string | null
}

export const trackedAddresses = createResource<TrackedAddress, TrackedAddressInput>(
  '/api/tracked_addresses',
)
