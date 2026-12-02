<script setup lang="ts">
import { computed } from 'vue'
import {
  formatAmount,
  formatDate,
  formatDiff,
  formatUsd,
  messageText,
  providerTitle,
  sourceTitle,
  statusInfo,
  type TransactionDetails,
} from '@/api/transactions'

const props = defineProps<{ transaction: TransactionDetails }>()

const t = computed(() => props.transaction)

const rateStages = computed(() =>
  [
    { stage: 'pending', title: 'Курси на момент виявлення', from: t.value.occurredAt },
    { stage: 'confirmed', title: 'Курси на момент підтвердження', from: t.value.confirmedAt },
  ]
    .map((s) => ({ ...s, rates: t.value.rates.filter((r) => r.stage === s.stage) }))
    .filter((s) => s.rates.length),
)

const validTitle = computed(() =>
  t.value.valid === undefined ? 'Не перевірено' : t.value.valid ? 'Так' : 'Ні',
)
</script>

<template>
  <div class="d-flex flex-wrap ga-2 mb-4">
    <v-chip :color="statusInfo(t.status).color">{{ statusInfo(t.status).title }}</v-chip>
    <v-chip v-if="t.manuallyConfirmed" color="info" prepend-icon="mdi-account-check">
      Підтверджено вручну
    </v-chip>
  </div>

  <v-table density="compact" class="mb-6">
    <tbody>
      <tr>
        <th>Хеш</th>
        <td><code class="text-break">{{ t.hash }}</code></td>
      </tr>
      <tr>
        <th>Отримувач</th>
        <td><code class="text-break">{{ t.address ?? '—' }}</code></td>
      </tr>
      <tr>
        <th>Відправник</th>
        <td><code class="text-break">{{ t.fromAddress ?? '—' }}</code></td>
      </tr>
      <tr>
        <th>Виявлено через</th>
        <td>{{ sourceTitle(t.source) }}</td>
      </tr>
      <tr>
        <th>Монета</th>
        <td>{{ t.symbol ?? '—' }}</td>
      </tr>
      <tr>
        <th>Провайдер</th>
        <td>{{ providerTitle(t.provider) }}</td>
      </tr>
      <tr>
        <th>Валідна</th>
        <td>
          {{ validTitle }}
          <div v-if="t.validMessage" class="text-medium-emphasis">{{ t.validMessage }}</div>
        </td>
      </tr>
    </tbody>
  </v-table>

  <v-row class="mb-2">
    <v-col cols="12" md="6">
      <h3 class="text-title-medium mb-2">Виявлення</h3>
      <v-table density="compact">
        <tbody>
          <tr>
            <th>Час у блокчейні</th>
            <td>{{ formatDate(t.occurredAt) }}</td>
          </tr>
          <tr>
            <th>Виявлено</th>
            <td>
              {{ formatDate(t.createdAt) }}
              <div class="text-medium-emphasis">
                через {{ formatDiff(t.occurredAt, t.createdAt) }}
              </div>
            </td>
          </tr>
          <tr>
            <th>Сума</th>
            <td>{{ formatAmount(t.amount) }} {{ t.symbol }}</td>
          </tr>
          <tr>
            <th>Комісія</th>
            <td>{{ formatAmount(t.fee) }} {{ t.symbol }}</td>
          </tr>
        </tbody>
      </v-table>
    </v-col>
    <v-col cols="12" md="6">
      <h3 class="text-title-medium mb-2">Підтвердження</h3>
      <v-table density="compact">
        <tbody>
          <tr>
            <th>Час у блокчейні</th>
            <td>{{ formatDate(t.confirmedAt) }}</td>
          </tr>
          <tr>
            <th>Статус змінено</th>
            <td>{{ formatDate(t.statusUpdatedAt) }}</td>
          </tr>
          <tr>
            <th>Сума</th>
            <td>{{ formatAmount(t.confirmedAmount) }} {{ t.symbol }}</td>
          </tr>
          <tr>
            <th>Комісія</th>
            <td>{{ formatAmount(t.confirmedFee) }} {{ t.symbol }}</td>
          </tr>
        </tbody>
      </v-table>
    </v-col>
  </v-row>

  <template v-for="s in rateStages" :key="s.stage">
    <h3 class="text-title-medium mb-2">{{ s.title }}</h3>
    <v-table density="compact" class="mb-6">
      <thead>
        <tr>
          <th>Провайдер</th>
          <th>Курс</th>
          <th>Час курсу</th>
          <th>Сума, $</th>
          <th>Комісія, $</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="rate in s.rates" :key="rate.provider">
          <td>{{ providerTitle(rate.provider) }}</td>
          <td>{{ formatUsd(rate.rateUsd) }}</td>
          <td>
            {{ formatDate(rate.rateAt) }}
            <div class="text-medium-emphasis">
              різниця {{ formatDiff(s.from, rate.rateAt) }}
            </div>
          </td>
          <td>{{ formatUsd(rate.amountUsd) }}</td>
          <td>{{ formatUsd(rate.feeUsd) }}</td>
        </tr>
      </tbody>
    </v-table>
  </template>

  <h3 class="text-title-medium mb-2">Перевірка статусу</h3>
  <v-table density="compact" class="mb-6">
    <tbody>
      <tr>
        <th>Наступна перевірка</th>
        <td>{{ formatDate(t.nextStatusCheckAt) }}</td>
      </tr>
      <tr>
        <th>Перевірок виконано</th>
        <td>{{ t.statusCheckCount }}</td>
      </tr>
      <tr>
        <th>Оновлено</th>
        <td>{{ formatDate(t.updatedAt) }}</td>
      </tr>
    </tbody>
  </v-table>

  <v-expansion-panels variant="accordion">
    <v-expansion-panel v-if="t.messageHistory.length" title="Історія">
      <v-expansion-panel-text>
        <div v-for="(m, i) in t.messageHistory.map(messageText)" :key="i" class="mb-1">
          <span v-if="m.at" class="text-medium-emphasis mr-2">{{ formatDate(m.at) }}</span>
          {{ m.text }}
        </div>
      </v-expansion-panel-text>
    </v-expansion-panel>
    <v-expansion-panel v-if="t.providerPayload !== undefined" title="Відповідь провайдера">
      <v-expansion-panel-text>
        <pre class="text-body-small">{{ JSON.stringify(t.providerPayload, null, 2) }}</pre>
      </v-expansion-panel-text>
    </v-expansion-panel>
  </v-expansion-panels>
</template>

<style scoped>
th {
  white-space: nowrap;
  width: 1%;
}
pre {
  white-space: pre-wrap;
  word-break: break-all;
}
.text-break {
  word-break: break-all;
}
</style>
