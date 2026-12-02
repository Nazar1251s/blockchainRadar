<script setup lang="ts">
import { onMounted, reactive } from 'vue'
import {
  cryptoapisSubscriptions,
  eventTypeTitle,
  type CryptoapisSubscription,
} from '@/api/cryptoapisSubscriptions'
import { formatDate } from '@/api/transactions'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useCrudDelete } from '@/composables/useCrudDelete'
import { useCrudList } from '@/composables/useCrudList'

const headers = [
  { title: 'ID', key: 'id', width: 80, sortable: false },
  { title: 'Адреса', key: 'address', sortable: false },
  { title: 'Подія', key: 'eventType', sortable: false },
  { title: 'ID у Crypto APIs', key: 'referenceId', sortable: false },
  { title: 'Створено', key: 'createdAt', sortable: false },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

const { items, total, page, itemsPerPage, loading, reload } = useCrudList(cryptoapisSubscriptions)

const crudDelete = reactive(
  useCrudDelete<CryptoapisSubscription>(cryptoapisSubscriptions, { onRemoved: reload }),
)

onMounted(reload)
</script>

<template>
  <h1 class="text-headline-small mb-4">Підписки Crypto APIs</h1>

  <v-alert class="mb-4" type="info" variant="tonal">
    Crypto APIs надсилає вебхук, коли на адресу приходить транзакція. Підписки для нових адрес
    створює воркер кожні 10 хвилин (команда <code>app:cryptoapis:sync</code>), якщо задано
    <code>CRYPTO_APIS_TOKEN</code>. Коли ліміт підписок вичерпано, найстаріша видаляється.
  </v-alert>

  <v-data-table-server
    v-model:page="page"
    v-model:items-per-page="itemsPerPage"
    :headers="headers"
    :items="items"
    :items-length="total"
    :items-per-page-options="[10, 25, 50, 100]"
    items-per-page-text="На сторінці:"
    :loading="loading"
    no-data-text="Підписок немає"
  >
    <template #[`item.address`]="{ item }">
      <code>{{ item.address }}</code>
      <v-chip v-if="!item.trackedAddress" size="small" color="warning" class="ml-1">
        адресу видалено
      </v-chip>
    </template>
    <template #[`item.eventType`]="{ item }">
      {{ eventTypeTitle(item.eventType) }}
      <v-chip v-if="!item.active" size="small" class="ml-1">неактивна</v-chip>
    </template>
    <template #[`item.referenceId`]="{ item }">
      <code>{{ item.referenceId }}</code>
    </template>
    <template #[`item.createdAt`]="{ item }">{{ formatDate(item.createdAt) }}</template>
    <template #[`item.actions`]="{ item }">
      <v-btn
        icon="mdi-delete"
        variant="text"
        size="small"
        aria-label="Видалити"
        @click="crudDelete.ask(item)"
      />
    </template>
  </v-data-table-server>

  <ConfirmDialog
    v-model="crudDelete.open"
    title="Видалити підписку?"
    text="Підписку буде видалено і в Crypto APIs. Якщо адреса ще відстежується, синхронізація створить її знову."
    :loading="crudDelete.removing"
    @confirm="crudDelete.remove"
  />
</template>
