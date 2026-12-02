<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { chains, currencyTitle, type Chain } from '@/api/chains'
import { trackedAddresses, type TrackedAddress } from '@/api/trackedAddresses'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useCrudDelete } from '@/composables/useCrudDelete'
import { useCrudForm } from '@/composables/useCrudForm'
import { useCrudList } from '@/composables/useCrudList'
import { useNoticeStore } from '@/stores/notice'

const headers = [
  { title: 'ID', key: 'id', width: 80, sortable: false },
  { title: 'Адреса', key: 'address', sortable: false },
  { title: 'Мережа', key: 'chain', sortable: false },
  { title: 'Валідна', key: 'valid', sortable: false },
  { title: 'Опитано', key: 'transactionsCheckedAt', sortable: false },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

const notice = useNoticeStore()
const search = ref<string | null>('')
const chainList = ref<Chain[]>([])

const chainOptions = computed(() =>
  chainList.value.map((chain) => ({
    value: chain['@id'],
    title: currencyTitle(chain.currency) + (chain.active ? '' : ' (неактивна)'),
  })),
)

function chainTitle(iri: string) {
  return chainOptions.value.find(({ value }) => value === iri)?.title ?? '—'
}

const { items, total, page, itemsPerPage, loading, reload } = useCrudList(trackedAddresses, {
  query: () => ({ address: search.value }),
  search: [search],
})

const crudForm = reactive(
  useCrudForm(trackedAddresses, {
    empty: () => ({ address: '', chain: null }),
    toInput: ({ address, chain }) => ({ address, chain }),
    onSaved: reload,
  }),
)

const crudDelete = reactive(
  useCrudDelete<TrackedAddress>(trackedAddresses, {
    onRemoved: reload,
    conflict: 'Адресу не можна видалити: до неї прив’язані транзакції',
  }),
)

onMounted(async () => {
  reload()
  try {
    chainList.value = (await chains.list()).member
  } catch (e) {
    notice.error(e)
  }
})
</script>

<template>
  <div class="d-flex align-center mb-4">
    <h1 class="text-headline-small">Адреси</h1>
    <v-spacer />
    <v-btn color="primary" prepend-icon="mdi-plus" @click="crudForm.show()">Додати</v-btn>
  </div>

  <v-text-field
    v-model="search"
    label="Пошук за адресою"
    prepend-inner-icon="mdi-magnify"
    clearable
    hide-details
    class="mb-4"
  />

  <v-data-table-server
    v-model:page="page"
    v-model:items-per-page="itemsPerPage"
    :headers="headers"
    :items="items"
    :items-length="total"
    :items-per-page-options="[10, 25, 50, 100]"
    items-per-page-text="На сторінці:"
    :loading="loading"
    no-data-text="Адрес немає"
  >
    <template #[`item.address`]="{ item }">
      <code>{{ item.address }}</code>
      <v-icon
        v-if="item.cryptoapisError"
        icon="mdi-alert"
        color="warning"
        size="small"
        class="ml-1"
        :title="`Підписка Crypto APIs: ${item.cryptoapisError}`"
      />
    </template>
    <template #[`item.transactionsCheckedAt`]="{ item }">
      {{ item.transactionsCheckedAt ? new Date(item.transactionsCheckedAt).toLocaleString('uk-UA') : '—' }}
    </template>
    <template #[`item.chain`]="{ item }">{{ chainTitle(item.chain) }}</template>
    <template #[`item.valid`]="{ item }">
      <v-chip :color="item.valid ? 'success' : undefined" size="small">
        {{ item.valid ? 'Так' : 'Ні' }}
      </v-chip>
    </template>
    <template #[`item.actions`]="{ item }">
      <v-btn
        icon="mdi-swap-horizontal"
        variant="text"
        size="small"
        aria-label="Транзакції"
        title="Транзакції"
        :to="{ name: 'transactions', query: { trackedAddress: item['@id'] } }"
      />
      <v-btn
        icon="mdi-pencil"
        variant="text"
        size="small"
        aria-label="Змінити"
        @click="crudForm.show(item)"
      />
      <v-btn
        icon="mdi-delete"
        variant="text"
        size="small"
        aria-label="Видалити"
        @click="crudDelete.ask(item)"
      />
    </template>
  </v-data-table-server>

  <v-dialog v-model="crudForm.open" max-width="560" :persistent="crudForm.saving">
    <v-card :title="crudForm.editing ? 'Змінити адресу' : 'Нова адреса'">
      <v-form @submit.prevent="crudForm.save">
        <v-card-text>
          <v-alert
            v-if="crudForm.formError"
            class="mb-4"
            type="error"
            variant="tonal"
            :text="crudForm.formError"
          />
          <v-text-field
            v-model="crudForm.form.address"
            label="Адреса"
            maxlength="128"
            :error-messages="crudForm.errors.address"
          />
          <v-select
            v-model="crudForm.form.chain"
            label="Мережа"
            :items="chainOptions"
            no-data-text="Спершу додай мережу"
            :error-messages="crudForm.errors.chain"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="crudForm.saving" @click="crudForm.open = false">Скасувати</v-btn>
          <v-btn type="submit" color="primary" :loading="crudForm.saving">Зберегти</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>

  <ConfirmDialog
    v-model="crudDelete.open"
    title="Видалити адресу?"
    :text="crudDelete.item?.address ?? ''"
    :loading="crudDelete.removing"
    @confirm="crudDelete.remove"
  />
</template>
