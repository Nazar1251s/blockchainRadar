import { createResource, type Entity } from './resource'

/** Значення збігаються з App\Enum\Currency на бекенді */
const currencies: Record<string, string> = {
  bitcoin: 'Bitcoin',
}

export interface Chain extends Entity {
  active: boolean
  currency: string
}

/** Мережі задаються на бекенді, змінювати можна лише active */
export interface ChainInput {
  active: boolean
}

export const chains = createResource<Chain, ChainInput>('/api/chains')

export function currencyTitle(currency: string) {
  return currencies[currency] ?? currency
}
