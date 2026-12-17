<script setup>
import { toasts } from './api'
</script>

<template>
  <RouterView />
  <div class="fixed bottom-4 right-4 z-50 space-y-2 max-w-sm" role="status" aria-live="polite">
    <div v-for="t in toasts" :key="t.id" :class="['rounded-lg px-4 py-3 text-sm text-white shadow-lg', t.type === 'error' ? 'bg-red-700' : 'bg-green-700']">{{ t.message }}</div>
  </div>
</template>
