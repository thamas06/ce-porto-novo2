<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import { X } from 'lucide-vue-next'

defineProps({ title: String, wide: Boolean })
const emit = defineEmits(['close'])
const box = ref()
const key = (e) => { if (e.key === 'Escape') emit('close') }
onMounted(() => { document.addEventListener('keydown', key); box.value.querySelector('input, select, textarea')?.focus() })
onUnmounted(() => document.removeEventListener('keydown', key))
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-40 bg-slate-900/50 flex items-start sm:items-center justify-center p-4 overflow-y-auto" @mousedown.self="emit('close')">
      <div ref="box" role="dialog" aria-modal="true" :aria-label="title" :class="['bg-white rounded-xl shadow-xl w-full', wide ? 'max-w-3xl' : 'max-w-lg']">
        <header class="flex items-center justify-between px-5 py-4 border-b border-slate-200">
          <h2 class="font-semibold text-slate-900">{{ title }}</h2>
          <button type="button" class="icon-btn" aria-label="Fermer" @click="emit('close')"><X class="size-5" /></button>
        </header>
        <div class="p-5 max-h-[75vh] overflow-y-auto"><slot /></div>
      </div>
    </div>
  </Teleport>
</template>
