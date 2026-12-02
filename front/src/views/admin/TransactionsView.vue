<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  formatAmount,
  formatDate,
  sourceTitle,
  statusInfo,
  transactions,
  transactionSources,
  transactionStatuses,
  type Transaction,
  type TransactionDetails as Details,
} from '@/api/transactions'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import TransactionDetails from '@/components/TransactionDetails.vue'
import { useCrudList } from '@/composables/useCrudList'
import { useAuthStore } from '@/stores/auth'
import { useNoticeStore } from '@/stores/notice'

const headers = [
  { title: 'ID', key: 'id', width: 80, sortable: false },
  { title: 'Хеш', key: 'hash', sortable: false },
  { title: 'Статус', key: 'status', sortable: false },
  { title: 'Валідна', key: 'valid', sortable: false, align: 'center' as const },
  { title: 'Сума', key: 'amount', sortable: false, align: 'end' as const },
  { title: 'Отримувач', key: 'address', sortable: false },
  { title: 'Час у блокчейні', key: 'occurredAt', sortable: false },
  { title: 'Джерело', key: 'source', sortable: false },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

const notice = useNoticeStore()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const status = ref<string | null>(null)
const source = ref<string | null>(null)
const valid = ref<string | null>(null)
const validOptions = [
  { value: 'true', title: 'Валідні' },
  { value: 'false', title: 'Невалідні' },
]
const hash = ref<string | null>('')
const address = ref<string | null>('')
/** Фільтр з посилання на сторінці адрес: /admin/transactions?trackedAddress=/api/tracked_addresses/1 */
const trackedAddress = ref(
  typeof route.query.trackedAddress === 'string' ? route.query.trackedAddress : null,
)

const { items, total, page, itemsPerPage, loading, reload, resetPage } = useCrudList(transactions, {
  query: () => ({
    status: status.value,
    source: source.value,
    valid: valid.value,
    hash: hash.value,
    address: address.value,
    trackedAddress: trackedAddress.value,
  }),
  filters: [status, source, valid],
  search: [hash, address],
})

function clearTrackedAddress() {
  trackedAddress.value = null
  router.replace({ query: {} })
  resetPage()
}

// Картка транзакції

const detailsOpen = ref(false)
const details = ref<Details | null>(null)
const detailsLoading = ref(false)

async function show(item: Transaction) {
  details.value = null
  explanation.value = null
  detailsOpen.value = true
  detailsLoading.value = true
  try {
    details.value = await transactions.get(item['@id'])
  } catch (e) {
    notice.error(e)
    detailsOpen.value = false
  } finally {
    detailsLoading.value = false
  }
}

// AI-пояснення

const explanation = ref<string | null>(null)
const explaining = ref(false)
/** Блок пояснення: картка довга й прокручується, тож показуємо його користувачу явно */
const explanationBlock = ref<{ $el: HTMLElement } | null>(null)

async function showExplanation() {
  await nextTick()
  explanationBlock.value?.$el.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
}

async function explain() {
  if (!details.value || explaining.value) return
  const iri = details.value['@id']
  explaining.value = true
  showExplanation()
  try {
    const { text } = await transactions.explain(iri)
    // Поки чекали, могли відкрити іншу транзакцію
    if (details.value?.['@id'] !== iri) return
    explanation.value = text
    showExplanation()
  } catch (e) {
    notice.error(e)
  } finally {
    explaining.value = false
  }
}

// Ручне підтвердження

const confirmOpen = ref(false)
const confirming = ref(false)

async function confirm() {
  if (!details.value || confirming.value) return
  confirming.value = true
  try {
    details.value = await transactions.confirm(details.value['@id'])
    notice.success('Транзакцію підтверджено')
    await reload()
  } catch (e) {
    notice.error(e)
  } finally {
    confirming.value = false
    confirmOpen.value = false
  }
}

onMounted(reload)
</script>

<template>
  <h1 class="text-headline-small mb-4">Транзакції</h1>

  <v-row dense class="mb-2">
    <v-col cols="12" sm="4" md="2">
      <v-select
        v-model="status"
        label="Статус"
        :items="transactionStatuses"
        clearable
        hide-details
      />
    </v-col>
    <v-col cols="12" sm="4" md="2">
      <v-select v-model="valid" label="Валідність" :items="validOptions" clearable hide-details />
    </v-col>
    <v-col cols="12" sm="4" md="2">
      <v-select
        v-model="source"
        label="Джерело"
        :items="transactionSources"
        clearable
        hide-details
      />
    </v-col>
    <v-col cols="12" md="3">
      <v-text-field
        v-model="hash"
        label="Пошук за хешем"
        prepend-inner-icon="mdi-magnify"
        clearable
        hide-details
      />
    </v-col>
    <v-col cols="12" md="3">
      <v-text-field
        v-model="address"
        label="Пошук за адресою отримувача"
        prepend-inner-icon="mdi-magnify"
        clearable
        hide-details
      />
    </v-col>
  </v-row>

  <v-chip v-if="trackedAddress" class="mb-4" closable @click:close="clearTrackedAddress">
    Лише для відстежуваної адреси {{ trackedAddress }}
  </v-chip>

  <v-data-table-server
    v-model:page="page"
    v-model:items-per-page="itemsPerPage"
    :headers="headers"
    :items="items"
    :items-length="total"
    :items-per-page-options="[10, 25, 50, 100]"
    items-per-page-text="На сторінці:"
    :loading="loading"
    no-data-text="Транзакцій немає"
    hover
    @click:row="(_: unknown, { item }: { item: Transaction }) => show(item)"
  >
    <template #[`item.hash`]="{ item }">
      <code :title="item.hash">{{ item.hash.slice(0, 10) }}…{{ item.hash.slice(-6) }}</code>
    </template>
    <template #[`item.status`]="{ item }">
      <v-chip :color="statusInfo(item.status).color" size="small">
        {{ statusInfo(item.status).title }}
      </v-chip>
      <v-icon
        v-if="item.manuallyConfirmed"
        icon="mdi-account-check"
        size="small"
        class="ml-1"
        title="Підтверджено вручну"
      />
    </template>
    <template #[`item.valid`]="{ item }">
      <v-icon
        v-if="item.valid !== undefined"
        :icon="item.valid ? 'mdi-check' : 'mdi-alert-circle'"
        :color="item.valid ? 'success' : 'error'"
        size="small"
        :title="item.validMessage ?? (item.valid ? 'Валідна' : 'Невалідна')"
      />
      <span v-else class="text-medium-emphasis" title="Не перевірено">—</span>
    </template>
    <template #[`item.source`]="{ item }">{{ sourceTitle(item.source) }}</template>
    <template #[`item.amount`]="{ item }">
      {{ formatAmount(item.amount) }} {{ item.symbol }}
    </template>
    <template #[`item.address`]="{ item }">
      <code :title="item.address">
        {{ item.address.slice(0, 10) }}…{{ item.address.slice(-6) }}
      </code>
    </template>
    <template #[`item.occurredAt`]="{ item }">{{ formatDate(item.occurredAt) }}</template>
    <template #[`item.actions`]="{ item }">
      <v-btn
        icon="mdi-eye"
        variant="text"
        size="small"
        aria-label="Відкрити"
        @click.stop="show(item)"
      />
    </template>
  </v-data-table-server>

  <v-dialog v-model="detailsOpen" max-width="900" scrollable>
    <v-card :title="details ? `Транзакція #${details.id}` : 'Транзакція'" :loading="detailsLoading">
      <v-card-text>
        <TransactionDetails v-if="details" :transaction="details" />
        <v-alert
          v-if="explanation || explaining"
          ref="explanationBlock"
          class="mt-4"
          type="info"
          variant="tonal"
          icon="mdi-robot-outline"
          title="Пояснення"
        >
          <div v-if="explanation" class="text-pre-wrap">{{ explanation }}</div>
          <div v-else class="d-flex align-center ga-2">
            <v-progress-circular indeterminate size="16" width="2" />
            Модель аналізує транзакцію… Перший запит після простою може тривати до хвилини.
          </div>
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-btn
          v-if="details && details.status !== 'confirmed'"
          color="success"
          prepend-icon="mdi-check"
          @click="confirmOpen = true"
        >
          Підтвердити вручну
        </v-btn>
        <v-btn
          v-if="details && auth.user?.aiEnabled"
          prepend-icon="mdi-robot-outline"
          :loading="explaining"
          :disabled="!!explanation"
          @click="explain"
        >
          Пояснити
        </v-btn>
        <v-spacer />
        <v-btn @click="detailsOpen = false">Закрити</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <ConfirmDialog
    v-model="confirmOpen"
    title="Підтвердити транзакцію вручну?"
    text="Статус стане «Підтверджена», автоматична перевірка в блокчейні для неї припиниться."
    confirm-text="Підтвердити"
    confirm-color="success"
    :loading="confirming"
    @confirm="confirm"
  />
</template>
