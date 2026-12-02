<script setup lang="ts">
import { RouterView } from 'vue-router'
import { useNoticeStore } from '@/stores/notice'

const notice = useNoticeStore()
</script>

<template>
  <v-app>
    <RouterView />
    <v-snackbar v-model="notice.open" :color="notice.color">{{ notice.text }}</v-snackbar>
  </v-app>
</template>
