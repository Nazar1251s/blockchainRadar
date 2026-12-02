<script setup lang="ts">
import { onMounted, ref } from 'vue'
import {
  channelTitle,
  levelInfo,
  logChannels,
  logLevels,
  systemLogs,
} from '@/api/systemLogs'
import { formatDate } from '@/api/transactions'
import { useCrudList } from '@/composables/useCrudList'

const headers = [
  { title: 'Час', key: 'createdAt', sortable: false, width: 190 },
  { title: 'Рівень', key: 'level', sortable: false, width: 160 },
  { title: 'Розділ', key: 'channel', sortable: false, width: 130 },
  { title: 'Подія', key: 'message', sortable: false },
  { title: 'Користувач', key: 'userEmail', sortable: false },
  { title: 'IP', key: 'ip', sortable: false },
  { title: '', key: 'data-table-expand', sortable: false, width: 48 },
]

const level = ref<string | null>(null)
const channel = ref<string | null>(null)
const message = ref<string | null>('')
const userEmail = ref<string | null>('')
const from = ref<string | null>(null)
const to = ref<string | null>(null)

const { items, total, page, itemsPerPage, loading, reload } = useCrudList(systemLogs, {
  query: () => ({
    level: level.value,
    channel: channel.value,
    message: message.value,
    userEmail: userEmail.value,
    'createdAt[after]': from.value,
    // «По» включно: до кінця дня
    'createdAt[before]': to.value ? `${to.value} 23:59:59` : null,
  }),
  filters: [level, channel, from, to],
  search: [message, userEmail],
})

onMounted(reload)
</script>

<template>
  <div class="d-flex align-center mb-4">
    <h1 class="text-headline-small">Системні логи</h1>
    <v-spacer />
    <v-btn
      variant="text"
      prepend-icon="mdi-refresh"
      :loading="loading"
      @click="reload"
    >
      Оновити
    </v-btn>
  </div>

  <v-row dense class="mb-2">
    <v-col cols="12" sm="6" md="2">
      <v-select v-model="level" label="Рівень" :items="logLevels" clearable hide-details />
    </v-col>
    <v-col cols="12" sm="6" md="2">
      <v-select v-model="channel" label="Розділ" :items="logChannels" clearable hide-details />
    </v-col>
    <v-col cols="12" md="3">
      <v-text-field
        v-model="message"
        label="Пошук у тексті"
        prepend-inner-icon="mdi-magnify"
        clearable
        hide-details
      />
    </v-col>
    <v-col cols="12" md="2">
      <v-text-field
        v-model="userEmail"
        label="Користувач"
        prepend-inner-icon="mdi-account-search"
        clearable
        hide-details
      />
    </v-col>
    <v-col cols="6" md="auto">
      <v-text-field v-model="from" label="З" type="date" clearable hide-details />
    </v-col>
    <v-col cols="6" md="auto">
      <v-text-field v-model="to" label="По" type="date" clearable hide-details />
    </v-col>
  </v-row>

  <v-data-table-server
    v-model:page="page"
    v-model:items-per-page="itemsPerPage"
    :headers="headers"
    :items="items"
    :items-length="total"
    :items-per-page-options="[25, 50, 100]"
    items-per-page-text="На сторінці:"
    item-value="id"
    :loading="loading"
    no-data-text="Записів немає"
    show-expand
  >
    <template #[`item.createdAt`]="{ item }">{{ formatDate(item.createdAt) }}</template>
    <template #[`item.level`]="{ item }">
      <v-chip
        :color="levelInfo(item.level).color"
        :prepend-icon="levelInfo(item.level).icon"
        size="small"
        label
      >
        {{ levelInfo(item.level).title }}
      </v-chip>
    </template>
    <template #[`item.channel`]="{ item }">{{ channelTitle(item.channel) }}</template>
    <template #[`item.message`]="{ item }">
      <span class="text-pre-wrap">{{ item.message }}</span>
    </template>
    <template #[`item.userEmail`]="{ item }">{{ item.userEmail ?? 'система' }}</template>
    <template #[`item.ip`]="{ item }">{{ item.ip ?? '—' }}</template>
    <template #[`item.data-table-expand`]="{ item, internalItem, isExpanded, toggleExpand }">
      <v-btn
        v-if="item.context"
        :icon="isExpanded(internalItem) ? 'mdi-chevron-up' : 'mdi-chevron-down'"
        :aria-label="isExpanded(internalItem) ? 'Сховати деталі' : 'Показати деталі'"
        variant="text"
        size="small"
        @click="toggleExpand(internalItem)"
      />
    </template>
    <template #expanded-row="{ columns, item }">
      <tr>
        <td :colspan="columns.length">
          <pre class="text-body-small py-2">{{ JSON.stringify(item.context, null, 2) }}</pre>
        </td>
      </tr>
    </template>
  </v-data-table-server>
</template>
