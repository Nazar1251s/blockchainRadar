<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { proxies, proxyLogs, proxyTypes, type Proxy, type ProxyLog } from '@/api/proxies'
import { formatDate } from '@/api/transactions'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useCrudDelete } from '@/composables/useCrudDelete'
import { useCrudForm } from '@/composables/useCrudForm'
import { useCrudList } from '@/composables/useCrudList'
import { useNoticeStore } from '@/stores/notice'

const headers = [
  { title: 'ID', key: 'id', width: 80, sortable: false },
  { title: 'Адреса', key: 'host', sortable: false },
  { title: 'Протокол', key: 'type', sortable: false },
  { title: 'Логін', key: 'login', sortable: false },
  { title: 'Активний', key: 'active', sortable: false },
  { title: 'Останній запит', key: 'lastRequestAt', sortable: false },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

const logHeaders = [
  { title: 'Час', key: 'requestedAt', sortable: false },
  { title: 'Через', key: 'proxy', sortable: false },
  { title: 'Результат', key: 'ok', sortable: false },
  { title: 'URL', key: 'url', sortable: false },
]

const notice = useNoticeStore()
const items = ref<Proxy[]>([])
const loading = ref(false)

async function reload() {
  loading.value = true
  try {
    items.value = (await proxies.list()).member
  } catch (e) {
    notice.error(e)
  } finally {
    loading.value = false
  }
}

const proxyTitles = computed(() =>
  Object.fromEntries(items.value.map((p) => [p['@id'], `${p.host}:${p.port}`])),
)

function proxyTitle(iri: string | undefined) {
  return iri ? (proxyTitles.value[iri] ?? iri) : 'напряму'
}

// Журнал запитів

const {
  items: logs,
  total: logsTotal,
  page: logsPage,
  itemsPerPage: logsPerPage,
  loading: logsLoading,
  reload: reloadLogs,
} = useCrudList<ProxyLog>(proxyLogs)

const crudForm = reactive(
  useCrudForm(proxies, {
    empty: () => ({ host: '', port: null, type: 'http', login: null, password: null, active: true }),
    toInput: ({ host, port, type, login, active }) => ({
      host,
      port,
      type,
      login: login ?? null,
      password: null,
      active,
    }),
    onSaved: reload,
  }),
)

const crudDelete = reactive(useCrudDelete<Proxy>(proxies, { onRemoved: reload }))

async function toggle(item: Proxy, active: boolean | null) {
  try {
    await proxies.update(item['@id'], { active: !!active })
    item.active = !!active
  } catch (e) {
    notice.error(e)
  }
}

onMounted(() => {
  reload()
  reloadLogs()
})
</script>

<template>
  <div class="d-flex align-center mb-4">
    <h1 class="text-headline-small">Проксі</h1>
    <v-spacer />
    <v-btn color="primary" prepend-icon="mdi-plus" @click="crudForm.show()">Додати</v-btn>
  </div>

  <v-alert class="mb-4" type="info" variant="tonal">
    Через проксі йдуть запити до blockchain.info і blockchair (у них ліміти на IP). Щоразу береться
    активний проксі, яким найдавніше користувались; якщо він не відповів — наступний. Без активних
    проксі запити йдуть напряму з сервера.
  </v-alert>

  <v-data-table
    :headers="headers"
    :items="items"
    :loading="loading"
    no-data-text="Проксі немає — запити йдуть напряму"
    hide-default-footer
    :items-per-page="-1"
    class="mb-8"
  >
    <template #[`item.host`]="{ item }">
      <code>{{ item.host }}:{{ item.port }}</code>
    </template>
    <template #[`item.type`]="{ item }">
      {{ proxyTypes.find((t) => t.value === item.type)?.title ?? item.type }}
    </template>
    <template #[`item.login`]="{ item }">
      {{ item.login ?? '—' }}
      <v-icon v-if="item.passwordSet" icon="mdi-key" size="small" title="Пароль задано" />
    </template>
    <template #[`item.active`]="{ item }">
      <v-switch
        :model-value="item.active"
        color="primary"
        density="compact"
        hide-details
        @update:model-value="toggle(item, $event)"
      />
    </template>
    <template #[`item.lastRequestAt`]="{ item }">
      <template v-if="item.lastRequestAt">
        <v-icon
          :icon="item.lastRequestOk ? 'mdi-check-circle' : 'mdi-alert-circle'"
          :color="item.lastRequestOk ? 'success' : 'error'"
          size="small"
        />
        {{ formatDate(item.lastRequestAt) }}
        <div v-if="item.lastError" class="text-error text-body-small">{{ item.lastError }}</div>
      </template>
      <span v-else class="text-medium-emphasis">ще не використовувався</span>
    </template>
    <template #[`item.actions`]="{ item }">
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
  </v-data-table>

  <div class="d-flex align-center mb-2">
    <h2 class="text-title-large">Журнал запитів</h2>
    <v-spacer />
    <v-btn icon="mdi-refresh" variant="text" aria-label="Оновити" @click="reloadLogs" />
  </div>
  <v-data-table-server
    v-model:page="logsPage"
    v-model:items-per-page="logsPerPage"
    :headers="logHeaders"
    :items="logs"
    :items-length="logsTotal"
    :items-per-page-options="[25, 50, 100]"
    items-per-page-text="На сторінці:"
    :loading="logsLoading"
    no-data-text="Запитів ще не було (зберігаються тиждень)"
    density="compact"
  >
    <template #[`item.requestedAt`]="{ item }">{{ formatDate(item.requestedAt) }}</template>
    <template #[`item.proxy`]="{ item }">{{ proxyTitle(item.proxy) }}</template>
    <template #[`item.ok`]="{ item }">
      <v-chip :color="item.ok ? 'success' : 'error'" size="small">
        {{ item.statusCode ?? (item.ok ? 'OK' : 'помилка') }}
      </v-chip>
      <div v-if="item.error" class="text-error text-body-small">{{ item.error }}</div>
    </template>
    <template #[`item.url`]="{ item }">
      <code class="text-break">{{ item.url }}</code>
    </template>
  </v-data-table-server>

  <v-dialog v-model="crudForm.open" max-width="560" :persistent="crudForm.saving">
    <v-card :title="crudForm.editing ? 'Змінити проксі' : 'Новий проксі'">
      <v-form @submit.prevent="crudForm.save">
        <v-card-text>
          <v-alert
            v-if="crudForm.formError"
            class="mb-4"
            type="error"
            variant="tonal"
            :text="crudForm.formError"
          />
          <v-row dense>
            <v-col cols="8">
              <v-text-field
                v-model="crudForm.form.host"
                label="Адреса (IP або домен)"
                maxlength="255"
                :error-messages="crudForm.errors.host"
              />
            </v-col>
            <v-col cols="4">
              <v-text-field
                v-model.number="crudForm.form.port"
                label="Порт"
                type="number"
                :error-messages="crudForm.errors.port"
              />
            </v-col>
          </v-row>
          <v-select
            v-model="crudForm.form.type"
            label="Протокол"
            :items="proxyTypes"
            :error-messages="crudForm.errors.type"
          />
          <v-text-field
            v-model="crudForm.form.login"
            label="Логін"
            maxlength="255"
            autocomplete="off"
            :error-messages="crudForm.errors.login"
          />
          <v-text-field
            v-model="crudForm.form.password"
            label="Пароль"
            type="password"
            maxlength="255"
            autocomplete="new-password"
            :hint="crudForm.editing?.passwordSet ? 'Залиш порожнім, щоб не змінювати' : ''"
            persistent-hint
            :error-messages="crudForm.errors.password"
          />
          <v-switch v-model="crudForm.form.active" label="Активний" color="primary" hide-details />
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
    title="Видалити проксі?"
    :text="crudDelete.item ? `${crudDelete.item.host}:${crudDelete.item.port}` : ''"
    :loading="crudDelete.removing"
    @confirm="crudDelete.remove"
  />
</template>

<style scoped>
.text-break {
  word-break: break-all;
}
</style>
