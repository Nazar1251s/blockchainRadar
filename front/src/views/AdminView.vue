<script setup lang="ts">
import { ref } from 'vue'
import { RouterView } from 'vue-router'
import { useLogout } from '@/composables/useLogout'
import { useAuthStore } from '@/stores/auth'
import logo from '@/assets/logo.svg'

const auth = useAuthStore()
const { logout, loading } = useLogout()
// null: на широкому екрані меню відкрите, на вузькому закрите
const drawer = ref<boolean | null>(null)
</script>

<template>
  <v-navigation-drawer v-model="drawer">
    <v-list nav>
      <v-list-item
        prepend-icon="mdi-view-dashboard"
        title="Головна"
        :to="{ name: 'admin' }"
        exact
      />
      <v-list-item prepend-icon="mdi-link-variant" title="Мережі" :to="{ name: 'chains' }" />
      <v-list-item prepend-icon="mdi-wallet" title="Адреси" :to="{ name: 'addresses' }" />
      <v-list-item
        prepend-icon="mdi-swap-horizontal"
        title="Транзакції"
        :to="{ name: 'transactions' }"
      />
      <v-list-item prepend-icon="mdi-server-network" title="Проксі" :to="{ name: 'proxies' }" />
      <v-list-item
        prepend-icon="mdi-webhook"
        title="Підписки Crypto APIs"
        :to="{ name: 'cryptoapis' }"
      />
      <v-list-item
        prepend-icon="mdi-shield-check"
        title="Білий список IP"
        :to="{ name: 'white-list' }"
      />
      <v-list-item
        prepend-icon="mdi-text-box-search-outline"
        title="Системні логи"
        :to="{ name: 'system-logs' }"
      />
    </v-list>
  </v-navigation-drawer>

  <v-app-bar title="Blockchain Radar">
    <template #prepend>
      <v-app-bar-nav-icon aria-label="Меню" @click="drawer = !drawer" />
      <img :src="logo" alt="" width="36" height="36" />
    </template>
    <template #append>
      <span class="mr-2">{{ auth.user?.email }}</span>
      <v-btn icon="mdi-logout" aria-label="Вийти" :loading="loading" @click="logout" />
    </template>
  </v-app-bar>

  <v-main>
    <v-container><RouterView /></v-container>
  </v-main>
</template>
