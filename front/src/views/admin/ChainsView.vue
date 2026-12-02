<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { chains, currencyTitle, type Chain } from '@/api/chains'
import { useNoticeStore } from '@/stores/notice'

const headers = [
  { title: 'ID', key: 'id', width: 80 },
  { title: 'Валюта', key: 'currency' },
  { title: 'Активна', key: 'active', sortable: false },
]

const notice = useNoticeStore()
const items = ref<Chain[]>([])
const loading = ref(false)
const toggling = ref<number | null>(null)

async function reload() {
  loading.value = true
  try {
    items.value = (await chains.list()).member
  } catch (e) {
    notice.error(e)
  } finally {
    loading.value = false
  }
}

async function toggle(item: Chain, active: boolean | null) {
  toggling.value = item.id
  try {
    Object.assign(item, await chains.update(item['@id'], { active: !!active }))
  } catch (e) {
    notice.error(e)
  } finally {
    toggling.value = null
  }
}

onMounted(reload)
</script>

<template>
  <h1 class="text-headline-small mb-4">Мережі</h1>

  <v-data-table
    :headers="headers"
    :items="items"
    :loading="loading"
    no-data-text="Мереж немає"
    hide-default-footer
    :items-per-page="-1"
  >
    <template #[`item.currency`]="{ item }">{{ currencyTitle(item.currency) }}</template>
    <template #[`item.active`]="{ item }">
      <v-switch
        :model-value="item.active"
        color="primary"
        density="compact"
        hide-details
        :loading="toggling === item.id"
        :disabled="toggling === item.id"
        :aria-label="`Активна: ${currencyTitle(item.currency)}`"
        @update:model-value="toggle(item, $event)"
      />
    </template>
  </v-data-table>
</template>
