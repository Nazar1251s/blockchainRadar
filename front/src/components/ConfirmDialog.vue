<script setup lang="ts">
withDefaults(
  defineProps<{
    title: string
    text: string
    loading?: boolean
    confirmText?: string
    confirmColor?: string
  }>(),
  { confirmText: 'Видалити', confirmColor: 'error' },
)
const open = defineModel<boolean>({ required: true })
const emit = defineEmits<{ confirm: [] }>()
</script>

<template>
  <v-dialog v-model="open" max-width="420" :persistent="loading">
    <v-card :title="title" :text="text">
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="loading" @click="open = false">Скасувати</v-btn>
        <v-btn :color="confirmColor" :loading="loading" @click="emit('confirm')">
          {{ confirmText }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
