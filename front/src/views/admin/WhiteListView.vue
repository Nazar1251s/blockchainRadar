<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { users, type User } from '@/api/users'
import { whiteLists, whiteListTypes, whiteListTypeTitle, type WhiteList } from '@/api/whiteLists'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useCrudDelete } from '@/composables/useCrudDelete'
import { useCrudForm } from '@/composables/useCrudForm'
import { useCrudList } from '@/composables/useCrudList'
import { useAuthStore } from '@/stores/auth'
import { useNoticeStore } from '@/stores/notice'

const headers = [
  { title: 'ID', key: 'id', width: 80, sortable: false },
  { title: 'IP', key: 'ip', sortable: false },
  { title: 'Доступ', key: 'type', sortable: false },
  { title: 'Користувачі', key: 'users', sortable: false },
  { title: 'Коментар', key: 'comment', sortable: false },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

const notice = useNoticeStore()
const auth = useAuthStore()
const search = ref<string | null>('')
const userList = ref<User[]>([])

const userOptions = computed(() =>
  userList.value.map((user) => ({ value: user['@id'], title: user.email })),
)

function userTitle(iri: string) {
  return userOptions.value.find(({ value }) => value === iri)?.title ?? iri
}

const { items, total, page, itemsPerPage, loading, reload } = useCrudList(whiteLists, {
  query: () => ({ ip: search.value }),
  search: [search],
})

const crudForm = reactive(
  useCrudForm(whiteLists, {
    empty: () => ({ ip: '', type: null, comment: null, users: [] }),
    toInput: ({ ip, type, comment, users }) => ({
      ip,
      type: type ?? null,
      comment: comment ?? null,
      users: [...users],
    }),
    onSaved: reload,
  }),
)

const crudDelete = reactive(useCrudDelete<WhiteList>(whiteLists, { onRemoved: reload }))

onMounted(async () => {
  reload()
  try {
    userList.value = (await users.list()).member
  } catch (e) {
    notice.error(e)
  }
})
</script>

<template>
  <div class="d-flex align-center mb-4">
    <h1 class="text-headline-small">Білий список IP</h1>
    <v-spacer />
    <v-btn color="primary" prepend-icon="mdi-plus" @click="crudForm.show()">Додати</v-btn>
  </div>

  <v-alert
    v-if="auth.user && !auth.user.ipWhiteListEnabled"
    class="mb-4"
    type="warning"
    variant="tonal"
  >
    Перевірку IP вимкнено (<code>IP_WHITELIST_ENABLED=false</code>): записи нижче зараз ні на що не
    впливають, доступ відкритий з будь-якого IP.
  </v-alert>
  <v-alert v-else class="mb-4" type="info" variant="tonal">
    Твій поточний IP: <code>{{ auth.user?.ip ?? 'невідомо' }}</code>. Доступ є лише з IP, який
    дозволяє хоча б один запис (для всіх або для конкретного користувача, тип «Web» чи «Web і API»).
    Не видали запис, через який заходиш сам: повернути доступ можна лише з консолі командою
    <code>app:white-list:add</code>.
  </v-alert>

  <v-text-field
    v-model="search"
    label="Пошук за IP"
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
    no-data-text="Записів немає"
  >
    <template #[`item.ip`]="{ item }">
      <code>{{ item.ip }}</code>
    </template>
    <template #[`item.type`]="{ item }">{{ whiteListTypeTitle(item.type) }}</template>
    <template #[`item.users`]="{ item }">
      <span v-if="!item.users.length" class="text-medium-emphasis">—</span>
      <v-chip v-for="iri in item.users" :key="iri" size="small" class="mr-1">
        {{ userTitle(iri) }}
      </v-chip>
    </template>
    <template #[`item.comment`]="{ item }">{{ item.comment ?? '' }}</template>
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
  </v-data-table-server>

  <v-dialog v-model="crudForm.open" max-width="560" :persistent="crudForm.saving">
    <v-card :title="crudForm.editing ? 'Змінити запис' : 'Новий запис'">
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
            v-model="crudForm.form.ip"
            label="IP"
            maxlength="64"
            hint="IPv4 чи IPv6, або діапазон CIDR: 192.168.0.0/24, 2001:db8::/32"
            :error-messages="crudForm.errors.ip"
          />
          <v-select
            v-model="crudForm.form.type"
            label="Доступ"
            :items="whiteListTypes"
            :error-messages="crudForm.errors.type"
          />
          <v-autocomplete
            v-model="crudForm.form.users"
            label="Користувачі"
            :items="userOptions"
            multiple
            chips
            closable-chips
            no-data-text="Користувачів немає"
            :error-messages="crudForm.errors.users"
          />
          <v-textarea
            v-model="crudForm.form.comment"
            label="Коментар"
            rows="2"
            auto-grow
            maxlength="255"
            :error-messages="crudForm.errors.comment"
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
    title="Видалити запис?"
    :text="crudDelete.item?.ip ?? ''"
    :loading="crudDelete.removing"
    @confirm="crudDelete.remove"
  />
</template>
